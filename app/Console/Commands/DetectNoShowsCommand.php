<?php

namespace App\Console\Commands;

use App\Services\CheckInService;
use App\Services\SettingsService;
use Illuminate\Console\Command;

/**
 * Runs every minute: confirmed bookings whose check-in window has closed
 * become no-shows (strike → warning / final warning / ban), unless the
 * machine was reported broken around that time.
 */
class DetectNoShowsCommand extends Command
{
    protected $signature = 'bookings:detect-no-shows {--force : Run even when the no-show policy is switched off}';

    protected $description = 'Mark missed bookings as no-shows and apply the strike ladder.';

    public function handle(SettingsService $settings, CheckInService $checkIns): int
    {
        if (! $settings->bool('no_show_policy_enabled') && ! $this->option('force')) {
            $this->info('The no-show policy is switched off (setting no_show_policy_enabled). Nothing to do.');

            return Command::SUCCESS;
        }

        $counts = $checkIns->processMissedBookings();

        $this->info('No-show check finished.');
        $this->line("- No-shows recorded: {$counts['no_shows']}");
        $this->line("- Excused (machine reported broken): {$counts['excused']}");

        return Command::SUCCESS;
    }
}
