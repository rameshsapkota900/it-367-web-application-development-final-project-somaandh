<?php

namespace App\Policies;

use App\Models\StrikeAppeal;
use App\Models\User;

/**
 * Only admins review appeals.
 */
class StrikeAppealPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function review(User $user, StrikeAppeal $appeal): bool
    {
        return $user->isAdmin();
    }
}
