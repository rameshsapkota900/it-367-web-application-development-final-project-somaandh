<?php

namespace App\Console\Commands;

use App\Services\AttendanceService;
use Illuminate\Console\Command;

/**
 * Runs every minute: a shift still open at closing time (22:00 by default) is
 * closed at closing time. Shifts from earlier days (the scheduler was down) are
 * closed at the closing time of the day they started, never later.
 */
class AutoClockOutCommand extends Command
{
    protected $signature = 'attendance:auto-clock-out';

    protected $description = 'Close shifts that are still open at closing time.';

    public function handle(AttendanceService $attendance): int
    {
        $closed = $attendance->closeOverdueShifts();

        $this->info("Closed {$closed} open shift(s) at closing time.");

        return Command::SUCCESS;
    }
}
