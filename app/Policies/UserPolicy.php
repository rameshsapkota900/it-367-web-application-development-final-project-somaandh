<?php

namespace App\Policies;

use App\Models\User;

/**
 * Admins manage staff and student accounts.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, User $model): bool
    {
        return $user->isAdmin() || $user->is($model);
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, User $model): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, User $model): bool
    {
        return $user->isAdmin() && ! $user->is($model);
    }

    public function restore(User $user, User $model): bool
    {
        return $user->isAdmin();
    }

    /**
     * Ban/unban a student or waive their strikes.
     */
    public function discipline(User $user, User $model): bool
    {
        return $user->isAdmin() && $model->isStudent();
    }
}
