<?php

namespace App\Notifications;

use App\Models\StrikeAppeal;

/**
 * Sent to admins when a student appeals a strike.
 */
class AppealSubmitted extends LaundryNotification
{
    public function __construct(public StrikeAppeal $appeal)
    {
        $this->appeal->loadMissing('user');
    }

    public function type(): string
    {
        return 'appeal_submitted';
    }

    public function title(): string
    {
        return 'New strike appeal';
    }

    public function message(): string
    {
        return "{$this->appeal->user->name} appealed a strike: \"{$this->appeal->message}\"";
    }

    public function data(): array
    {
        return ['appeal_id' => $this->appeal->id, 'strike_id' => $this->appeal->strike_id];
    }
}
