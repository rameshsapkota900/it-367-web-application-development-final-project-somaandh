<?php

namespace App\Policies;

use App\Models\SpecialClosure;
use App\Models\User;

/**
 * Everyone can view closures; staff and admins manage them.
 */
class SpecialClosurePolicy
{
    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isStaffOrAdmin();
    }

    public function update(User $user, SpecialClosure $closure): bool
    {
        return $user->isStaffOrAdmin();
    }

    public function delete(User $user, SpecialClosure $closure): bool
    {
        return $user->isStaffOrAdmin();
    }
}
