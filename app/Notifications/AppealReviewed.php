<?php

namespace App\Notifications;

use App\Models\StrikeAppeal;

/**
 * Sent to the student when an admin approves or rejects their appeal.
 */
class AppealReviewed extends LaundryNotification
{
    public function __construct(public StrikeAppeal $appeal) {}

    public function type(): string
    {
        return 'appeal_'.$this->appeal->status;
    }

    public function title(): string
    {
        return $this->appeal->status === 'approved' ? 'Appeal approved' : 'Appeal rejected';
    }

    public function message(): string
    {
        $message = $this->appeal->status === 'approved'
            ? 'Your appeal was approved and the strike was removed.'
            : 'Your appeal was rejected; the strike still counts.';

        return $this->appeal->review_note ? "{$message} Note: {$this->appeal->review_note}" : $message;
    }

    public function data(): array
    {
        return ['appeal_id' => $this->appeal->id, 'status' => $this->appeal->status];
    }
}
