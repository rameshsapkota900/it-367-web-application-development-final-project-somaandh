<?php

namespace App\Support;

use Illuminate\Notifications\Notification;
use Throwable;

/**
 * Sends a notification without letting a delivery problem (for example the mail
 * server being down) break the action that caused it. The in-app (database)
 * notification is written first; a failed email is logged and skipped.
 */
class SafeNotify
{
    public static function send(?object $notifiable, Notification $notification): void
    {
        if ($notifiable === null) {
            return;
        }

        try {
            $notifiable->notify($notification);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
