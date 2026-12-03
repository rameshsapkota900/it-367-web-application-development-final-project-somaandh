<?php

namespace App\Policies;

use App\Models\Machine;
use App\Models\User;

/**
 * Authorization policy for Machine resources.
 * Laravel discovers this automatically by convention (Machine -> MachinePolicy).
 */
class MachinePolicy
{
    /**
     * Determine whether the user can view any machines.
     * All authenticated users (students, staff, admin) may view machines.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view a specific machine.
     */
    public function view(User $user, Machine $machine): bool
    {
        return true;
    }

    /**
     * Determine whether the user can create machines.
     * Only admins may add new machines to the facility.
     */
    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    /**
     * Determine whether the user can update the machine.
     * Staff and Admins may update machine details or operational statuses.
     */
    public function update(User $user, Machine $machine): bool
    {
        return $user->isStaffOrAdmin();
    }

    /**
     * Determine whether the user can delete (soft delete) the machine.
     * Only admins may delete machines.
     */
    public function delete(User $user, Machine $machine): bool
    {
        return $user->isAdmin();
    }
}
