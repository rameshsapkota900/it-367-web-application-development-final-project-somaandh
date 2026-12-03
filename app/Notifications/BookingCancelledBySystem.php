<?php

namespace App\Notifications;

use App\Models\Booking;

/**
 * Sent when a holiday, an hours change, maintenance or a ban cancels a booking (never a strike).
 */
class BookingCancelledBySystem extends LaundryNotification
{
    protected bool $sendMail = true;

    /**
     * @param  array{machine_id: int, machine_number: string, booking_date: string, start_time: string}|null  $suggestion
     */
    public function __construct(public Booking $booking, public string $reason, public ?array $suggestion = null)
    {
        $this->booking->loadMissing('machine');
    }

    public function type(): string
    {
        return 'booking_cancelled_by_system';
    }

    public function title(): string
    {
        return 'Booking cancelled';
    }

    public function message(): string
    {
        $message = sprintf(
            'Your booking for %s on %s at %s was cancelled: %s. This does not count as a missed booking.',
            $this->booking->machine->machine_number,
            $this->booking->booking_date->format('j M Y'),
            substr((string) $this->booking->start_time, 0, 5),
            $this->reason,
        );

        if ($this->suggestion) {
            $message .= sprintf(
                ' The next free slot is %s on %s at %s.',
                $this->suggestion['machine_number'],
                $this->suggestion['booking_date'],
                $this->suggestion['start_time'],
            );
        }

        return $message;
    }

    public function data(): array
    {
        return [
            'booking_id' => $this->booking->id,
            'reason' => $this->reason,
            'suggestion' => $this->suggestion,
        ];
    }
}
