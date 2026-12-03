<?php

namespace App\Notifications;

/**
 * Sent when a booking ban ends or is lifted.
 */
class BanLifted extends LaundryNotification
{
    public function type(): string
    {
        return 'booking_restored';
    }

    public function title(): string
    {
        return 'Booking access restored';
    }

    public function message(): string
    {
        return 'Your booking access is restored. Please check in on time to avoid new strikes.';
    }
}
