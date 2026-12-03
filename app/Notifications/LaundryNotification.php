<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Base class for every laundry notification.
 *
 * Each notification is stored in the `notifications` table (the in-app bell)
 * with the same shape: type, title, message and extra data. Important ones are
 * also emailed (MAIL_MAILER=log while developing).
 */
abstract class LaundryNotification extends Notification
{
    /**
     * Also send this notification by email.
     */
    protected bool $sendMail = false;

    /**
     * Short machine-readable name, e.g. "booking_reminder".
     */
    abstract public function type(): string;

    abstract public function title(): string;

    abstract public function message(): string;

    /**
     * Extra fields for the frontend (ids, dates ...).
     *
     * @return array<string, mixed>
     */
    public function data(): array
    {
        return [];
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $this->sendMail ? ['database', 'mail'] : ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => $this->type(),
            'title' => $this->title(),
            'message' => $this->message(),
            'data' => $this->data(),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title())
            ->greeting("Hello {$notifiable->name},")
            ->line($this->message())
            ->salutation('AIU Laundry');
    }
}
