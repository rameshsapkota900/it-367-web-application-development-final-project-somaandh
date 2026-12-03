<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Strike;
use App\Models\User;
use App\Notifications\BanLifted;
use App\Notifications\BookingBanIssued;
use App\Notifications\StrikeIssued;
use App\Support\SafeNotify;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * No-show policy (rolling window, default 30 days):
 *   1st strike → warning
 *   2nd strike → final warning; the student may hold only 1 active booking
 *   3rd strike → booking ban (default 7 days); future bookings cancelled; strikes reset
 */
class StrikeService
{
    public function __construct(
        protected SettingsService $settings,
        protected CancellationService $cancellations,
    ) {}

    /**
     * Strikes that currently count towards a ban.
     */
    public function countingStrikes(User $student): int
    {
        return $student->strikes()->counting()->count();
    }

    /**
     * How many active bookings the student may hold right now.
     */
    public function bookingLimit(User $student): int
    {
        $threshold = $this->settings->int('strikes_before_ban');

        return $this->countingStrikes($student) >= $threshold - 1 && $threshold > 1
            ? $this->settings->int('max_active_bookings_on_final_warning')
            : $this->settings->int('max_active_bookings');
    }

    /**
     * Give a student a strike and apply the ladder.
     */
    public function issue(User $student, ?Booking $booking, string $reason, ?User $issuer = null): Strike
    {
        return DB::transaction(function () use ($student, $booking, $reason, $issuer) {
            $strike = Strike::create([
                'user_id' => $student->id,
                'booking_id' => $booking?->id,
                'reason' => $reason,
                'issued_by' => $issuer?->id,
                'expires_at' => now()->addDays($this->settings->int('strike_expiry_days')),
            ]);

            $count = $this->countingStrikes($student);
            $threshold = $this->settings->int('strikes_before_ban');
            $banDays = $this->settings->int('ban_days');

            if ($count >= $threshold) {
                $this->ban(
                    $student,
                    $banDays,
                    "{$threshold} missed bookings in {$this->settings->int('strike_expiry_days')} days",
                    fromStrikes: true,
                );
            } else {
                SafeNotify::send($student, new StrikeIssued($strike, $count, $threshold, $banDays));
            }

            return $strike;
        });
    }

    /**
     * Ban a student from booking. Future confirmed bookings are cancelled.
     * When the ban comes from strikes, those strikes are reset (used for this ban).
     */
    public function ban(User $student, int $days, string $reason, bool $fromStrikes = false): CarbonInterface
    {
        return DB::transaction(function () use ($student, $days, $reason, $fromStrikes) {
            $until = now()->addDays($days);

            // A shorter automatic ban never cuts short a longer ban that is already running
            if ($student->isBanned() && $student->banned_until->gt($until)) {
                $until = $student->banned_until->copy();
            }

            $student->update(['banned_until' => $until, 'ban_reason' => $reason]);

            if ($fromStrikes) {
                // One timestamp for every strike used by this ban: it identifies the ban later (see waive)
                $student->strikes()->counting()->update(['reset_at' => now()]);
            }

            $future = $student->bookings()
                ->where('status', 'confirmed')
                ->whereDate('booking_date', '>=', now()->toDateString())
                ->with(['machine', 'student'])
                ->get()
                ->filter(fn (Booking $b) => $b->startsAt()->isFuture());

            // These slots are usable by others, so the waitlist is told about them
            $this->cancellations->cancelMany($future, "booking suspended until {$until->format('j M Y')}", offerSlotsToWaitlist: true);

            SafeNotify::send($student, new BookingBanIssued($until, $reason));

            return $until;
        });
    }

    public function unban(User $student, bool $notify = true): void
    {
        $wasBanned = $student->banned_until !== null;

        $student->update(['banned_until' => null, 'ban_reason' => null]);

        if ($notify && $wasBanned) {
            SafeNotify::send($student, new BanLifted);
        }
    }

    /**
     * Remove a strike (staff decision, approved appeal or an undone no-show).
     * If the strike was part of a strike ban, the ban is lifted and the other
     * strikes of that ban count again.
     */
    public function waive(Strike $strike, User $by, string $reason): Strike
    {
        if ($strike->waived_at !== null) {
            throw ValidationException::withMessages(['strike' => ['This strike has already been waived.']]);
        }

        return DB::transaction(function () use ($strike, $by, $reason) {
            // Every strike used by one ban shares the same reset_at, so it names that ban
            $banMarker = $strike->reset_at;

            $strike->update([
                'waived_at' => now(),
                'waived_by' => $by->id,
                'waive_reason' => $reason,
            ]);

            $student = $strike->loadMissing('user')->user;

            // Only the ban that is running now can be lifted. A strike from an older,
            // finished ban must not undo the current one or revive other old strikes.
            $latestMarker = $banMarker === null
                ? null
                : $student->strikes()->whereNotNull('reset_at')->orderByDesc('reset_at')->first()?->reset_at;

            if ($banMarker !== null && $student->isBanned() && $latestMarker !== null && $latestMarker->equalTo($banMarker)) {
                $student->strikes()
                    ->where('reset_at', $banMarker)
                    ->whereNull('waived_at')
                    ->where('expires_at', '>', now())
                    ->update(['reset_at' => null]);

                $this->unban($student);
            }

            return $strike->fresh();
        });
    }

    /**
     * Everything a student needs to know about their standing.
     *
     * @return array<string, mixed>
     */
    public function standing(User $student): array
    {
        $threshold = $this->settings->int('strikes_before_ban');
        $counting = $this->countingStrikes($student);

        return [
            'counting_strikes' => $counting,
            'strikes_before_ban' => $threshold,
            'strike_window_days' => $this->settings->int('strike_expiry_days'),
            'level' => match (true) {
                $student->isBanned() => 'banned',
                $counting >= $threshold - 1 && $counting > 0 => 'final_warning',
                $counting > 0 => 'warning',
                default => 'good',
            },
            'is_banned' => $student->isBanned(),
            'banned_until' => $student->isBanned() ? $student->banned_until->toIso8601String() : null,
            'ban_reason' => $student->isBanned() ? $student->ban_reason : null,
            'active_booking_limit' => $this->bookingLimit($student),
            'no_show_policy_enabled' => $this->settings->bool('no_show_policy_enabled'),
        ];
    }
}
