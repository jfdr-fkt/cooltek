<?php

namespace App\Policies;

use App\Models\Booking;
use App\Models\User;

/**
 * Record-level access for jobs ("row-level security" in application code).
 * A technician can open and update ONLY the jobs assigned to them. Changing
 * the URL to another booking number returns 403.
 */
class BookingPolicy
{
    /** View a job's customer details (name, phone, address). */
    public function view(User $user, Booking $booking): bool
    {
        return $user->isAdmin() || $booking->isAssignedTo($user);
    }

    /** Start the job, save the report, record payment, complete or cancel on site. */
    public function work(User $user, Booking $booking): bool
    {
        return $user->isActive() && $booking->isAssignedTo($user);
    }

    /** Booking decisions (confirm, waitlist, decline, assign, reschedule). */
    public function manage(User $user, Booking $booking): bool
    {
        return $user->isAdmin() && $user->isActive();
    }
}
