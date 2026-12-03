<?php

/*
|--------------------------------------------------------------------------
| Laundry booking rules (defaults)
|--------------------------------------------------------------------------
|
| These are the default values of every booking rule. An admin can override
| any of them at runtime through PUT /api/admin/settings (stored in the
| `settings` table and read through App\Services\SettingsService).
|
*/

return [

    'settings' => [
        // BR2: maximum upcoming active bookings per student
        'max_active_bookings' => 2,

        // Limit while a student is on a final warning (2 active strikes)
        'max_active_bookings_on_final_warning' => 1,

        // BR2: a booking cannot be cancelled this close to its start
        'cancellation_cutoff_minutes' => 30,

        // How many days ahead a student may book
        'book_ahead_days' => 7,

        // Start times must fall on this step (08:00, 08:15, 08:30 ...)
        'start_time_step_minutes' => 15,

        // QR / staff check-in window around the start time
        'check_in_before_minutes' => 10,
        'check_in_after_minutes' => 10,

        // No-show policy: strikes count over a rolling window
        'strike_expiry_days' => 30,
        'strikes_before_ban' => 3,
        'ban_days' => 7,

        // Reminder sent this long before a booking starts
        'reminder_minutes' => 30,

        // The no-show policy needs students to check in (QR code or staff). Check-in is live, so
        // it is on: a booking nobody checks in to within the window becomes a no-show with a
        // warning. An admin can switch it off in Settings. LAUNDRY_NO_SHOW_POLICY changes the
        // built-in default (the test suite sets it to false so older tests start from a plain setup).
        'no_show_policy_enabled' => filter_var(env('LAUNDRY_NO_SHOW_POLICY', true), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    | Run the time-based jobs (missed check-ins, notices, auto clock-out ...) while
    | people use the app, at most every 5 seconds (App\Http\Middleware\RunDueJobs).
    | Keeps everything on time without a scheduler. Switched off in the test suite.
    */
    'run_jobs_on_requests' => (bool) env('LAUNDRY_RUN_JOBS_ON_REQUESTS', true),

    /*
    | Production seeding creates only this admin account (no demo data).
    */
    'admin' => [
        'name' => env('ADMIN_NAME', 'AIU Facilities Administrator'),
        'email' => env('ADMIN_EMAIL', 'admin@aiu.edu'),
        'password' => env('ADMIN_PASSWORD'),
    ],

];
