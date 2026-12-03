<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Machine;
use App\Models\User;
use App\Notifications\BookingConfirmed;
use App\Support\AnalyticsCache;
use App\Support\SafeNotify;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Business rules for creating and cancelling bookings (BR1, BR2) plus walk-ins.
 * Hours/closure checks come from ScheduleService; limits and bans from
 * StrikeService; adjustable values from SettingsService.
 */
class BookingService
{
    /**
     * Default maximum active upcoming bookings per student (BR2). The live
     * value is the `max_active_bookings` setting.
     */
    public const MAX_ACTIVE_BOOKINGS_PER_STUDENT = 2;

    /**
     * Default cancellation cut-off in minutes (BR2). The live value is the
     * `cancellation_cutoff_minutes` setting.
     */
    public const MINIMUM_CANCELLATION_MINUTES = 30;

    /**
     * Booking statuses that occupy a machine time slot.
     */
    public const ACTIVE_STATUSES = Booking::ACTIVE_STATUSES;

    public function __construct(
        protected SettingsService $settings,
        protected ScheduleService $schedule,
        protected StrikeService $strikes,
        protected CancellationService $cancellations,
    ) {}

    /**
     * Create a new booking enforcing Business Rules 1 & 2 inside a DB transaction.
     *
     * The student only chooses the start time. The end time is always calculated
     * here from the machine's own cycle length: end_time = start_time + cycle_minutes
     * (e.g. WM-01 has a 30-minute cycle, so a 09:00 booking ends at 09:30).
     *
     * @param  array{machine_id: int, booking_date: string, start_time: string}  $data
     *
     * @throws ValidationException
     */
    public function createBooking(User $student, array $data): Booking
    {
        $this->ensureNotBanned($student);

        $machine = Machine::findOrFail($data['machine_id']);
        $this->ensureMachineBookable($machine);

        $date = Carbon::parse($data['booking_date'])->startOfDay();
        $aheadDays = $this->settings->int('book_ahead_days');

        if ($date->gt(now()->startOfDay()->addDays($aheadDays))) {
            throw ValidationException::withMessages([
                'booking_date' => ["You can book at most {$aheadDays} days ahead."],
            ]);
        }

        $startAt = $date->copy()->setTimeFromTimeString(Carbon::parse($data['start_time'])->format('H:i:s'));
        $step = $this->settings->int('start_time_step_minutes');

        if ($startAt->second !== 0 || $startAt->minute % $step !== 0) {
            throw ValidationException::withMessages([
                'start_time' => ["Start times must be on a {$step}-minute step (e.g. 09:00, 09:".str_pad((string) $step, 2, '0', STR_PAD_LEFT).').'],
            ]);
        }

        $endAt = $startAt->copy()->addMinutes($machine->cycle_minutes);

        if (! $endAt->isSameDay($startAt)) {
            throw ValidationException::withMessages([
                'start_time' => ["This machine's {$machine->cycle_minutes}-minute cycle would finish after midnight."],
            ]);
        }

        // A slot that has already started cannot be booked (e.g. today at an earlier hour)
        if ($startAt->isPast()) {
            throw ValidationException::withMessages([
                'start_time' => ['The selected start time has already passed.'],
            ]);
        }

        // Opening hours (incl. Sabbath) and holidays/closures
        $this->ensureSlotOpen($machine, $startAt, $endAt);

        $booking = DB::transaction(function () use ($student, $machine, $startAt, $endAt) {
            // Serialise concurrent requests: the student first (quota, ban), then the machine (overlap)
            $this->lockStudentAndMachine($student, $machine);
            $this->ensureNotBanned($student);

            // Business Rule 2A: active booking quota (lower while on a final warning)
            $this->validateQuota($student);

            // Business Rule 1B: no overlapping active booking on the same machine and date
            $this->ensureNoOverlap($machine, $startAt, $endAt, lock: true);

            try {
                return Booking::create([
                    'student_id' => $student->id,
                    'machine_id' => $machine->id,
                    'booking_date' => $startAt->toDateString(),
                    'start_time' => $startAt->format('H:i:s'),
                    'end_time' => $endAt->format('H:i:s'),
                    'status' => 'confirmed',
                    'cancellation_reason' => null,
                ]);
            } catch (UniqueConstraintViolationException) {
                // Another request took the same slot between our check and insert (database-level guard).
                throw $this->slotTakenException();
            }
        });

        AnalyticsCache::forget();
        SafeNotify::send($student, new BookingConfirmed($booking));

        return $booking;
    }

    /**
     * Staff or admin puts a cancelled/completed booking back on the board.
     * The same rules as a new booking apply (ban, machine, hours, quota, overlap).
     *
     * @throws ValidationException
     */
    public function reactivateBooking(Booking $booking, string $status): Booking
    {
        $booking->loadMissing(['machine', 'student']);
        $machine = $booking->machine;
        $student = $booking->student;

        $startAt = $booking->startsAt();
        $endAt = $booking->endsAt();

        return DB::transaction(function () use ($booking, $status, $machine, $student, $startAt, $endAt) {
            $this->lockStudentAndMachine($student, $machine);
            $this->ensureMachineBookable($machine);

            if ($startAt->isFuture()) {
                $this->ensureNotBanned($student);
                $this->ensureSlotOpen($machine, $startAt, $endAt, field: 'status');
                $this->validateQuota($student);
            }

            $this->ensureNoOverlap($machine, $startAt, $endAt, lock: true, field: 'status', ignoreId: $booking->id);

            $booking->update([
                'status' => $status,
                'cancellation_reason' => null,
                'cancelled_by' => null,
            ]);
            AnalyticsCache::forget();

            return $booking;
        });
    }

    /**
     * Staff records a student using a free machine right now without a booking.
     * The booking starts now, lasts one cycle and is already checked in.
     *
     * @throws ValidationException
     */
    public function createWalkIn(User $student, Machine $machine, User $staff): Booking
    {
        $this->ensureNotBanned($student);
        $this->ensureMachineBookable($machine);

        $startAt = now()->startOfMinute();
        $endAt = $startAt->copy()->addMinutes($machine->cycle_minutes);

        if (! $endAt->isSameDay($startAt)) {
            throw ValidationException::withMessages([
                'machine_id' => ["This machine's {$machine->cycle_minutes}-minute cycle would finish after midnight."],
            ]);
        }

        $this->ensureSlotOpen($machine, $startAt, $endAt, field: 'machine_id');

        $booking = DB::transaction(function () use ($student, $machine, $staff, $startAt, $endAt) {
            $this->lockStudentAndMachine($student, $machine);
            $this->ensureNotBanned($student);
            $this->ensureNoOverlap($machine, $startAt, $endAt, lock: true, field: 'machine_id');

            $booking = Booking::create([
                'student_id' => $student->id,
                'machine_id' => $machine->id,
                'booking_date' => $startAt->toDateString(),
                'start_time' => $startAt->format('H:i:s'),
                'end_time' => $endAt->format('H:i:s'),
                'status' => 'in_progress',
                'is_walk_in' => true,
                'checked_in_at' => now(),
                'check_in_method' => 'staff',
                'checked_in_by' => $staff->id,
            ]);

            $machine->update(['status' => 'in_use']);

            return $booking;
        });

        AnalyticsCache::forget();

        return $booking;
    }

    /**
     * Business Rule 2A: a student may hold a limited number of upcoming active bookings
     * (2 by default, 1 while on a final warning).
     *
     * @throws ValidationException
     */
    public function validateQuota(User $student): void
    {
        $limit = $this->strikes->bookingLimit($student);

        // Only bookings that have not finished yet count: a cycle that already ended
        // (even if the status job has not marked it completed yet) frees the quota.
        $today = now()->toDateString();
        $time = now()->format('H:i:s');

        $activeCount = Booking::query()
            ->where('student_id', $student->id)
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->where(function ($q) use ($today, $time) {
                $q->whereDate('booking_date', '>', $today)
                    ->orWhere(fn ($q) => $q->whereDate('booking_date', $today)->where('end_time', '>', $time));
            })
            ->count();

        if ($activeCount >= $limit) {
            $message = $limit < $this->settings->int('max_active_bookings')
                ? "While you are on a final warning you may hold only {$limit} active booking."
                : "You have reached the maximum allowed limit of {$limit} active bookings.";

            throw ValidationException::withMessages(['student_id' => [$message]]);
        }
    }

    /**
     * Cancel an existing booking enforcing the cancellation cut-off rule (Business Rule 2B).
     *
     * @throws ValidationException
     */
    public function cancelBooking(Booking $booking, ?string $reason = null, ?User $by = null, bool $enforceCutoff = true): Booking
    {
        if (in_array($booking->status, ['cancelled', 'cancelled_by_system'], true)) {
            throw ValidationException::withMessages([
                'status' => ['This booking is already cancelled.'],
            ]);
        }

        if (in_array($booking->status, ['completed', 'no_show', 'in_progress'], true)) {
            $label = $booking->status === 'in_progress' ? 'A booking that has started' : 'Past completed bookings';

            throw ValidationException::withMessages([
                'status' => ["{$label} cannot be cancelled."],
            ]);
        }

        // Business Rule 2B: cancellation cut-off (30 minutes by default)
        $cutoff = $this->settings->int('cancellation_cutoff_minutes');

        if ($enforceCutoff && now()->diffInMinutes($booking->startsAt(), false) < $cutoff) {
            throw ValidationException::withMessages([
                'status' => ["Bookings cannot be cancelled less than {$cutoff} minutes before the scheduled time slot."],
            ]);
        }

        $booking->update([
            'status' => 'cancelled',
            'cancellation_reason' => $reason ?? 'Cancelled by student',
            'cancelled_by' => $by?->id,
        ]);

        $this->cancellations->slotFreed($booking);

        return $booking;
    }

    /**
     * @throws ValidationException
     */
    protected function ensureNotBanned(User $student): void
    {
        if ($student->isBanned()) {
            throw ValidationException::withMessages([
                'student_id' => ["Booking is suspended until {$student->banned_until->format('j M Y H:i')}."],
            ]);
        }
    }

    /**
     * Business Rule 1A: machines under maintenance (or retired) cannot be booked.
     *
     * @throws ValidationException
     */
    protected function ensureMachineBookable(Machine $machine): void
    {
        if ($machine->isUnderMaintenance()) {
            throw ValidationException::withMessages([
                'machine_id' => ['This machine is currently under maintenance and cannot be booked.'],
            ]);
        }

        if (! $machine->isBookable()) {
            throw ValidationException::withMessages([
                'machine_id' => ['This machine is out of service.'],
            ]);
        }
    }

    /**
     * The whole cycle must fit inside the opening hours for that weekday (it must
     * FINISH by closing time) and must not overlap a holiday or closure.
     *
     * @throws ValidationException
     */
    protected function ensureSlotOpen(Machine $machine, Carbon $startAt, Carbon $endAt, ?string $field = null): void
    {
        $problem = $this->schedule->slotProblem($machine, $startAt, $endAt);

        if ($problem) {
            throw ValidationException::withMessages([
                $field ?? $problem['field'] => [$problem['message']],
            ]);
        }
    }

    /**
     * Two slots overlap when one starts before the other ends and ends after the other starts.
     * Back-to-back slots (10:00–10:30 then 10:30–11:00) are allowed.
     *
     * @throws ValidationException
     */
    protected function ensureNoOverlap(Machine $machine, Carbon $startAt, Carbon $endAt, bool $lock = false, string $field = 'start_time', ?int $ignoreId = null): void
    {
        $conflict = Booking::query()
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->where('machine_id', $machine->id)
            ->whereDate('booking_date', $startAt->toDateString())
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->where('start_time', '<', $endAt->format('H:i:s'))
            ->where('end_time', '>', $startAt->format('H:i:s'))
            ->when($lock, fn ($q) => $q->lockForUpdate()) // Pessimistic lock inside transaction
            ->exists();

        if ($conflict) {
            throw $this->slotTakenException($field);
        }
    }

    /**
     * Take row locks on the student and the machine for the rest of the transaction.
     * An overlap or quota check only means something if no one else can book in
     * between, and a lock on "conflicting rows" does nothing when none exist yet.
     * Order is always student first, machine second, so two requests cannot deadlock.
     */
    protected function lockStudentAndMachine(User $student, Machine $machine): void
    {
        User::query()->whereKey($student->id)->lockForUpdate()->first();
        Machine::query()->withTrashed()->whereKey($machine->id)->lockForUpdate()->first();

        // The ban may have been issued while this request was waiting for the lock
        $student->refresh();
    }

    protected function slotTakenException(string $field = 'start_time'): ValidationException
    {
        return ValidationException::withMessages([
            $field => ['This machine is already reserved for the selected time slot.'],
        ]);
    }
}
