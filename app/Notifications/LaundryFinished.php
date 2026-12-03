<?php

namespace App\Notifications;

use App\Models\Booking;

/**
 * Sent when a checked-in booking reaches its end time.
 */
class LaundryFinished extends LaundryNotification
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
        return 'laundry_finished';
    }

    public function title(): string
    {
        return 'Your laundry is done';
    }

    public function message(): string
    {
        return "Your cycle on {$this->booking->machine->machine_number} has finished. Please collect your laundry so the next student can start.";
    }
}
