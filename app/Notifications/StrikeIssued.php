<?php

namespace App\Notifications;

use App\Models\Strike;

/**
 * Sent for the 1st (warning) and 2nd (final warning) strike.
 */
class StrikeIssued extends LaundryNotification
{
    protected bool $sendMail = true;

    public function __construct(public Strike $strike, public int $count, public int $threshold, public int $banDays)
    {
        $this->strike->loadMissing('booking.machine');
    }

    public function type(): string
    {
        return $this->isFinal() ? 'strike_final_warning' : 'strike_warning';
    }

    public function isFinal(): bool
    {
        return $this->count >= $this->threshold - 1;
    }

    public function title(): string
    {
        return $this->isFinal()
            ? "Final warning {$this->count}/{$this->threshold}"
            : "Warning {$this->count}/{$this->threshold}";
    }

    public function message(): string
    {
        $booking = $this->strike->booking;
        $missed = $booking
            ? sprintf('You did not check in to %s for %s within the check-in window, so the booking was released.', $booking->machine->machine_number, substr((string) $booking->start_time, 0, 5))
            : $this->strike->reason.'.';

        if ($this->isFinal()) {
            return "{$missed} One more missed booking suspends booking for {$this->banDays} days.";
        }

        $remaining = $this->threshold - $this->count;

        return "{$missed} Cancel at least 30 minutes ahead if you can't come. {$remaining} more missed bookings within the strike period will suspend booking for {$this->banDays} days.";
    }

    public function data(): array
    {
        return [
            'strike_id' => $this->strike->id,
            'count' => $this->count,
            'threshold' => $this->threshold,
            'expires_at' => $this->strike->expires_at->toIso8601String(),
        ];
    }
}
