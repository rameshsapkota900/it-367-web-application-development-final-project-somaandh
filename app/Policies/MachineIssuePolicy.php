<?php

namespace App\Policies;

use App\Models\MachineIssue;
use App\Models\User;

/**
 * Staff and admins report and track machine issues.
 */
class MachineIssuePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaffOrAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isStaffOrAdmin();
    }

    public function update(User $user, MachineIssue $issue): bool
    {
        return $user->isStaffOrAdmin();
    }
}
