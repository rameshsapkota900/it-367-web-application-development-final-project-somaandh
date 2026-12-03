<?php

namespace App\Notifications;

use App\Models\WaitlistEntry;

/**
 * Sent to the first waitlisted student when a slot of their machine type frees up.
 */
class WaitlistSlotAvailable extends LaundryNotification
{
    public function __construct(public WaitlistEntry $entry) {}

    public function type(): string
    {
        return 'waitlist_slot_available';
    }

    public function title(): string
    {
        return 'A slot is free';
    }

    public function message(): string
    {
        return "A {$this->entry->machine_type} slot just became free on {$this->entry->booking_date->format('j M Y')}. Book it before someone else does.";
    }

    public function data(): array
    {
        return [
            'machine_type' => $this->entry->machine_type,
            'booking_date' => $this->entry->booking_date->format('Y-m-d'),
        ];
    }
}
