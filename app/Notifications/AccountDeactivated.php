<?php

namespace App\Notifications;

/**
 * Emailed to a user whose account was deactivated (they can no longer sign in, so no in-app copy).
 */
class AccountDeactivated extends LaundryNotification
{
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function type(): string
    {
        return 'account_deactivated';
    }

    public function title(): string
    {
        return 'Account deactivated';
    }

    public function message(): string
    {
        return 'Your AIU Laundry account has been deactivated by an administrator. Contact the laundry office if you think this is a mistake.';
    }
}
