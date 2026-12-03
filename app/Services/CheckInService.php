<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Machine;
use App\Models\MachineIssue;
use App\Models\User;
use App\Support\AnalyticsCache;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Check-in (QR code on the machine, staff "Mark arrived" as the fallback)
 * and the no-show side of the policy.
 */
class CheckInService
{
    /**
     * A no-show that is older than this (after the check-in window closed) is recorded
     * but gives no strike. It only happens after the scheduler was down for a while.
     */
    public const STRIKE_LOOKBACK_HOURS = 24;

    public function __construct(
        protected SettingsService $settings,
        protected StrikeService $strikes,
        protected CancellationService $cancellations,
    ) {}

    /**
     * @return array{0: Carbon, 1: Carbon} when check-in opens and closes for a booking
     */
    public function window(Booking $booking): array
    {
        $start = $booking->startsAt();

        return [
            $start->copy()->subMinutes($this->settings->int('check_in_before_minutes')),
            $start->copy()->addMinutes($this->settings->int('check_in_after_minutes')),
        ];
    }

    /**
     * Student scans the QR code on a machine.
     *
     * @throws ValidationException
     */
    public function qrCheckIn(User $student, string $machineNumber, string $token): Booking
    {
        $machine = Machine::query()->where('machine_number', $machineNumber)->first();

        if (! $machine || ! hash_equals((string) $machine->qr_token, $token)) {
            throw ValidationException::withMessages(['token' => ['This QR code is not valid. Ask the staff to check you in.']]);
        }

        $now = now();
        $todays = Booking::query()
            ->where('student_id', $student->id)
            ->where('status', 'confirmed')
            ->whereDate('booking_date', $now->toDateString())
            ->with('machine')
            ->orderBy('start_time')
            ->get();

        $inWindow = $todays->first(function (Booking $b) use ($now) {
            [$opens, $closes] = $this->window($b);

            return $now->between($opens, $closes);
        });

        if ($inWindow && $inWindow->machine_id === $machine->id) {
            return $this->checkIn($inWindow, 'qr', null);
        }

        if ($inWindow) {
            throw ValidationException::withMessages(['machine_number' => ["This booking is for {$inWindow->machine->machine_number}."]]);
        }

        $onThisMachine = $todays->where('machine_id', $machine->id);
        $upcoming = $onThisMachine->first(fn (Booking $b) => $this->window($b)[0]->isFuture());

        if ($upcoming) {
            throw ValidationException::withMessages(['token' => ["Check-in opens at {$this->window($upcoming)[0]->format('H:i')}."]]);
        }

        $missed = $onThisMachine->last();

        if ($missed) {
            throw ValidationException::withMessages(['token' => ["The check-in window closed at {$this->window($missed)[1]->format('H:i')}. Ask the staff for help."]]);
        }

        throw ValidationException::withMessages(['machine_number' => ["You have no booking on {$machine->machine_number} today."]]);
    }

    /**
     * Staff fallback: mark the student as arrived (phone dead, QR damaged ...).
     * Allowed from the moment the window opens until the booking ends, same day.
     *
     * @throws ValidationException
     */
    public function markArrived(Booking $booking, User $staff): Booking
    {
        if ($booking->status !== 'confirmed') {
            throw ValidationException::withMessages(['status' => ['Only a confirmed booking can be checked in.']]);
        }

        [$opens] = $this->window($booking);

        if ($opens->isFuture()) {
            throw ValidationException::withMessages(['status' => ["Check-in opens at {$opens->format('H:i')}."]]);
        }

        if ($booking->endsAt()->isPast()) {
            throw ValidationException::withMessages(['status' => ['This booking has already ended.']]);
        }

        return $this->checkIn($booking, 'staff', $staff);
    }

    /**
     * Staff correction: reverse a check-in made by mistake.
     *
     * @throws ValidationException
     */
    public function undoCheckIn(Booking $booking): Booking
    {
        if ($booking->status !== 'in_progress' || $booking->is_walk_in) {
            throw ValidationException::withMessages(['status' => ['Only a checked-in booking (not a walk-in) can be undone.']]);
        }

        return DB::transaction(function () use ($booking) {
            $booking->update([
                'status' => 'confirmed',
                'checked_in_at' => null,
                'check_in_method' => null,
                'checked_in_by' => null,
            ]);

            $this->releaseMachineIfIdle($booking->machine_id);

            return $booking;
        });
    }

    /**
     * Staff confirms a no-show by hand (after the start time).
     *
     * @throws ValidationException
     */
    public function markNoShow(Booking $booking, User $staff): Booking
    {
        if ($booking->status !== 'confirmed') {
            throw ValidationException::withMessages(['status' => ['Only a confirmed booking can be marked as a no-show.']]);
        }

        if (! $this->settings->bool('no_show_policy_enabled')) {
            throw ValidationException::withMessages(['status' => ['The no-show policy is switched off, so no strikes are given.']]);
        }

        // The student may still check in until the window closes
        [, $closes] = $this->window($booking);

        if ($closes->isFuture()) {
            throw ValidationException::withMessages(['status' => ["The check-in window is open until {$closes->format('H:i')}. A booking can be a no-show after that."]]);
        }

        // Fairness: a machine reported broken around the slot is never the student's fault
        $booking->loadMissing('machine');

        if ($this->machineReportedBroken($booking)) {
            $this->cancellations->cancelBySystem($booking, "{$booking->machine->machine_number} was reported broken");

            return $booking->refresh();
        }

        return $this->recordNoShow($booking, $staff) ?? $booking->refresh();
    }

    /**
     * Staff correction: the student did come. The strike is waived (and any ban it caused lifted).
     *
     * @throws ValidationException
     */
    public function undoNoShow(Booking $booking, User $staff): Booking
    {
        if ($booking->status !== 'no_show') {
            throw ValidationException::withMessages(['status' => ['This booking is not marked as a no-show.']]);
        }

        return DB::transaction(function () use ($booking, $staff) {
            $booking->update([
                'status' => $booking->endsAt()->isPast() ? 'completed' : 'in_progress',
                'no_show_at' => null,
                'checked_in_at' => now(),
                'check_in_method' => 'staff',
                'checked_in_by' => $staff->id,
            ]);

            $strike = $booking->loadMissing('student')->student->strikes()
                ->where('booking_id', $booking->id)
                ->whereNull('waived_at')
                ->first();

            if ($strike) {
                $this->strikes->waive($strike, $staff, 'No-show undone by staff');
            }

            AnalyticsCache::forget();

            return $booking;
        });
    }

    /**
     * Scheduled job: every confirmed booking whose check-in window has closed
     * becomes a no-show (strike), unless its machine was reported broken
     * around that time (system cancel, no strike).
     *
     * @return array{no_shows: int, excused: int}
     */
    public function processMissedBookings(): array
    {
        $threshold = now()->subMinutes($this->settings->int('check_in_after_minutes'));
        $counts = ['no_shows' => 0, 'excused' => 0];

        Booking::query()
            ->where('status', 'confirmed')
            ->where(function ($q) use ($threshold) {
                $q->whereDate('booking_date', '<', $threshold->toDateString())
                    ->orWhere(function ($q) use ($threshold) {
                        $q->whereDate('booking_date', $threshold->toDateString())
                            ->where('start_time', '<=', $threshold->format('H:i:s'));
                    });
            })
            ->with(['machine', 'student'])
            ->orderBy('booking_date')
            ->orderBy('start_time')
            ->get()
            ->each(function (Booking $booking) use (&$counts, $threshold) {
                // One bad booking must never stop the others, so every booking is handled on its own
                try {
                    if ($booking->student === null) {
                        // The account was removed: nobody to strike, just free the slot
                        $this->cancellations->cancelBySystem($booking, 'The student account no longer exists');
                        $counts['excused']++;

                        return;
                    }

                    if ($this->machineReportedBroken($booking)) {
                        $this->cancellations->cancelBySystem($booking, "{$booking->machine->machine_number} was reported broken");
                        $counts['excused']++;

                        return;
                    }

                    // After an outage (or when the policy is switched on later) old bookings are
                    // recorded as no-shows but do not earn a strike, so nobody is banned for the past.
                    $stale = $booking->startsAt()->lt($threshold->copy()->subHours(self::STRIKE_LOOKBACK_HOURS));

                    if ($this->recordNoShow($booking, null, giveStrike: ! $stale)) {
                        $counts['no_shows']++;
                    }
                } catch (Throwable $e) {
                    report($e);
                }
            });

        return $counts;
    }

    protected function checkIn(Booking $booking, string $method, ?User $staff): Booking
    {
        return DB::transaction(function () use ($booking, $method, $staff) {
            $booking->update([
                'status' => 'in_progress',
                'checked_in_at' => now(),
                'check_in_method' => $method,
                'checked_in_by' => $staff?->id,
            ]);

            Machine::whereKey($booking->machine_id)->update(['status' => 'in_use']);
            AnalyticsCache::forget();

            return $booking->load('machine');
        });
    }

    /**
     * Record a no-show and (normally) give the strike. The booking row is locked and its
     * status checked again, so a student who checked in a moment ago is never struck and
     * two runs can never strike the same booking twice.
     *
     * @return Booking|null null when the booking was no longer confirmed
     *
     * @throws ValidationException when staff try to mark a booking that already changed
     */
    protected function recordNoShow(Booking $booking, ?User $staff, bool $giveStrike = true): ?Booking
    {
        return DB::transaction(function () use ($booking, $staff, $giveStrike) {
            $fresh = Booking::query()->whereKey($booking->id)->lockForUpdate()->first();

            if ($fresh === null || $fresh->status !== 'confirmed') {
                if ($staff !== null) {
                    throw ValidationException::withMessages(['status' => ['This booking has just changed. Reload and try again.']]);
                }

                return null;
            }

            $fresh->loadMissing(['machine', 'student']);
            $fresh->update(['status' => 'no_show', 'no_show_at' => now()]);

            if ($giveStrike) {
                $this->strikes->issue(
                    $fresh->student,
                    $fresh,
                    sprintf('Missed booking on %s, %s %s', $fresh->machine->machine_number, $fresh->booking_date->format('j M Y'), substr((string) $fresh->start_time, 0, 5)),
                    $staff,
                );
            }

            $this->cancellations->slotFreed($fresh);

            return $fresh;
        });
    }

    /**
     * Fairness rule: an issue reported on the machine from 30 minutes before the
     * slot until its end means the student is not to blame.
     */
    protected function machineReportedBroken(Booking $booking): bool
    {
        return MachineIssue::query()
            ->where('machine_id', $booking->machine_id)
            ->whereBetween('created_at', [$booking->startsAt()->subMinutes(30), $booking->endsAt()])
            ->exists();
    }

    protected function releaseMachineIfIdle(int $machineId): void
    {
        $stillInUse = Booking::query()
            ->where('machine_id', $machineId)
            ->where('status', 'in_progress')
            ->exists();

        if (! $stillInUse) {
            Machine::whereKey($machineId)->where('status', 'in_use')->update(['status' => 'available']);
        }
    }
}
