<?php

namespace App\Policies;

use App\Models\Booking;
use App\Models\User;

/**
 * Authorization policy for Booking resources.
 * Laravel auto-discovers this by convention (Booking -> BookingPolicy).
 */
class BookingPolicy
{
    /**
     * Determine whether the user can view any bookings.
     * All authenticated users may access the booking index (controller scopes output).
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view a specific booking.
     * A student may only view their own booking; staff and admins can view any booking.
     */
    public function view(User $user, Booking $booking): bool
    {
        return $booking->student_id === $user->id || $user->isStaffOrAdmin();
    }

    /**
     * Determine whether the user can create bookings.
     * Any authenticated user can create a booking.
     */
    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can update the booking.
     * Only staff and administrators may update booking details or statuses directly.
     */
    public function update(User $user, Booking $booking): bool
    {
        return $user->isStaffOrAdmin();
    }

    /**
     * Determine whether the user can cancel the booking.
     * The student owner can cancel their own booking, and staff/admins can cancel any booking.
     */
    public function cancel(User $user, Booking $booking): bool
    {
        return $booking->student_id === $user->id || $user->isStaffOrAdmin();
    }

    /**
     * Determine whether the user can delete the booking record entirely.
     * Only administrators may delete booking records from the system.
     */
    public function delete(User $user, Booking $booking): bool
    {
        return $user->isAdmin();
    }
}
