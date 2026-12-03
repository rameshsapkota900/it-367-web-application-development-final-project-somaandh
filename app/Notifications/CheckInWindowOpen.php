<?php

namespace App\Notifications;

use App\Models\Booking;

/**
 * Sent when the QR check-in window for a booking opens.
 */
class CheckInWindowOpen extends LaundryNotification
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
        return 'check_in_open';
    }

    public function title(): string
    {
        return 'Check in now';
    }

    public function message(): string
    {
        return "Check-in is open for {$this->slot()}. Scan the QR code on the machine, or ask the staff to mark you as arrived.";
    }
}
