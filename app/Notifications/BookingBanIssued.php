<?php

namespace App\Notifications;

use Carbon\CarbonInterface;

/**
 * Sent when a student is banned from booking (3rd strike or manual ban).
 */
class BookingBanIssued extends LaundryNotification
{
    protected bool $sendMail = true;

    public function __construct(public CarbonInterface $until, public string $reason) {}

    public function type(): string
    {
        return 'booking_suspended';
    }

    public function title(): string
    {
        return 'Booking suspended';
    }

    public function message(): string
    {
        return "Booking is suspended until {$this->until->format('j M Y H:i')} ({$this->reason}). You can still log in and view your bookings, and you can appeal a strike within 48 hours.";
    }

    public function data(): array
    {
        return [
            'banned_until' => $this->until->toIso8601String(),
            'reason' => $this->reason,
        ];
    }
}
