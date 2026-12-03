<?php

namespace App\Policies;

use App\Models\Strike;
use App\Models\User;

/**
 * Students see and appeal their own strikes; staff and admins waive them.
 */
class StrikePolicy
{
    public function view(User $user, Strike $strike): bool
    {
        return $user->isStaffOrAdmin() || $strike->user_id === $user->id;
    }

    public function waive(User $user, Strike $strike): bool
    {
        return $user->isStaffOrAdmin();
    }

    public function appeal(User $user, Strike $strike): bool
    {
        return $strike->user_id === $user->id;
    }
}
