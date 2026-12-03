<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Level-Up 2: Scheduled Command executing every 10 minutes to update past bookings and machine states
Schedule::command('laundry:update-statuses')->everyTenMinutes();

// Security: delete Sanctum tokens that expired more than 24 hours ago (SANCTUM_EXPIRATION)
Schedule::command('sanctum:prune-expired --hours=24')->daily();

// No-show policy: missed check-ins become no-shows → strike → warning / final warning / ban
// (does nothing while the admin setting no_show_policy_enabled is off)
Schedule::command('bookings:detect-no-shows')->everyMinute()->withoutOverlapping();

// Notifications: reminder before the start, "check in now", "your laundry is done"
Schedule::command('bookings:send-reminders')->everyMinute()->withoutOverlapping();

// Staff and admins are clocked out at closing time (22:00; Friday 19:00) if they forgot
Schedule::command('attendance:auto-clock-out')->everyMinute()->withoutOverlapping();

// Tidy up bans whose end date has passed and tell the student
Schedule::command('bans:release')->everyFiveMinutes();
