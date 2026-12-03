<?php

namespace App\Notifications;

/**
 * Sent after a user changes their password (all other sessions are signed out).
 */
class PasswordChanged extends LaundryNotification
{
    protected bool $sendMail = true;

    public function type(): string
    {
        return 'password_changed';
    }

    public function title(): string
    {
        return 'Password changed';
    }

    public function message(): string
    {
        return 'Your password was changed and all other devices were signed out. If this was not you, contact the laundry administrator.';
    }
}
