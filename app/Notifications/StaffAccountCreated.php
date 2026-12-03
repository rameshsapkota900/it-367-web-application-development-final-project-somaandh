<?php

namespace App\Notifications;

/**
 * Sent to a new staff member created by an admin. The temporary password is never included.
 */
class StaffAccountCreated extends LaundryNotification
{
    protected bool $sendMail = true;

    public function type(): string
    {
        return 'staff_account_created';
    }

    public function title(): string
    {
        return 'Your staff account is ready';
    }

    public function message(): string
    {
        return 'An administrator created your AIU Laundry staff account. Sign in with the temporary password you were given; you will be asked to choose your own password.';
    }
}
