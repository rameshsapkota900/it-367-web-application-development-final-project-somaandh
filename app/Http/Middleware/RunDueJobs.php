<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Keeps the laundry "live" even when no scheduler is running (php artisan serve on a
 * laptop, or a sleeping free server): while people use the app, the time-based jobs
 * run at most once every INTERVAL_SECONDS, before the request is answered, so the
 * answer already shows the result.
 *
 *  - missed check-ins become no-shows with a warning / final warning / ban
 *  - reminders, "check in now" and "laundry done" notices
 *  - finished bookings are completed and machines freed
 *  - shifts still open at closing time are closed
 *  - expired bans are lifted
 *
 * Every job is safe to run twice, so it can run next to the real scheduler.
 */
class RunDueJobs
{
    public const INTERVAL_SECONDS = 5;

    /**
     * The jobs, in the same order as routes/console.php.
     */
    public const JOBS = [
        'bookings:detect-no-shows',
        'bookings:send-reminders',
        'laundry:update-statuses',
        'attendance:auto-clock-out',
        'bans:release',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (config('laundry.run_jobs_on_requests') && Cache::add('laundry:due-jobs', true, self::INTERVAL_SECONDS)) {
            self::runJobs();
        }

        return $next($request);
    }

    /**
     * Run every job now (also used right after an admin saves the settings, so a changed rule
     * takes effect at once instead of at the next interval). Does nothing when running jobs on
     * requests is switched off.
     */
    public static function runNow(): void
    {
        if (config('laundry.run_jobs_on_requests')) {
            Cache::put('laundry:due-jobs', true, self::INTERVAL_SECONDS);
            self::runJobs();
        }
    }

    protected static function runJobs(): void
    {
        foreach (self::JOBS as $job) {
            try {
                Artisan::call($job);
            } catch (Throwable $e) {
                // A failing job must never break the page the student is looking at
                report($e);
            }
        }
    }
}
