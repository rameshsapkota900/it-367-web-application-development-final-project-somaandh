<?php

namespace App\Notifications;

/**
 * Tells every student and staff member that the laundry's schedule changed: a holiday or
 * closure was added, changed or removed, or a weekday's opening hours changed.
 * In-app only (the bell and the pop-up), so announcing to everyone does not send hundreds of emails.
 */
class ScheduleAnnouncement extends LaundryNotification
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(protected string $heading, protected string $body, protected array $details = []) {}

    public function type(): string
    {
        return 'schedule_announcement';
    }

    public function title(): string
    {
        return $this->heading;
    }

    public function message(): string
    {
        return $this->body;
    }

    /**
     * @return array<string, mixed>
     */
    public function data(): array
    {
        return $this->details;
    }
}
