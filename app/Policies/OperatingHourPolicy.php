<?php

namespace App\Policies;

use App\Models\OperatingHour;
use App\Models\User;

/**
 * Everyone can view the weekly hours; staff and admins edit them.
 */
class OperatingHourPolicy
{
    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function update(User $user, OperatingHour $operatingHour): bool
    {
        return $user->isStaffOrAdmin();
    }
}
