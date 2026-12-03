<?php

namespace App\Notifications;

use App\Models\Booking;

/**
 * Sent when a booking is created.
 */
class BookingConfirmed extends LaundryNotification
{
    public function __construct(public Booking $booking)
    {
        $this->booking->loadMissing('machine');
    }

    private function slot(): string
    {
        return sprintf(
            '%s on %s at %s',
            $this->booking->machine->machine_number,
            $this->booking->booking_date->format('j M Y'),
            substr((string) $this->booking->start_time, 0, 5),
        );
    }

    public function data(): array
    {
        return [
            'booking_id' => $this->booking->id,
            'machine_id' => $this->booking->machine_id,
            'booking_date' => $this->booking->booking_date->format('Y-m-d'),
            'start_time' => (string) $this->booking->start_time,
            'end_time' => (string) $this->booking->end_time,
        ];
    }

    public function type(): string
    {
        return 'booking_confirmed';
    }

    public function title(): string
    {
        return 'Booking confirmed';
    }

    public function message(): string
    {
        return "Your booking for {$this->slot()} is confirmed. It ends at ".substr((string) $this->booking->end_time, 0, 5).'.';
    }
}
