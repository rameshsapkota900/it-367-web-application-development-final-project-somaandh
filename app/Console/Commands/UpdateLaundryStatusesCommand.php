<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Models\Machine;
use App\Services\SettingsService;
use App\Support\AnalyticsCache;
use Illuminate\Console\Command;

class UpdateLaundryStatusesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'laundry:update-statuses';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Transition expired laundry bookings to completed and liberate finished machines back to available.';

    /**
     * Execute the console command.
     */
    public function handle(SettingsService $settings): int
    {
        $today = now()->toDateString();
        $currentTime = now()->format('H:i:s');

        // With the no-show policy on, only checked-in bookings complete; a confirmed
        // booking nobody checked in to is left for bookings:detect-no-shows.
        $finishing = $settings->bool('no_show_policy_enabled') ? ['in_progress'] : ['confirmed', 'in_progress'];

        // 1. Transition past bookings to 'completed'
        $completedBookingsCount = Booking::query()
            ->whereIn('status', $finishing)
            ->where(function ($query) use ($today, $currentTime) {
                $query->whereDate('booking_date', '<', $today)
                    ->orWhere(function ($subQuery) use ($today, $currentTime) {
                        $subQuery->whereDate('booking_date', '=', $today)
                            ->where('end_time', '<=', $currentTime);
                    });
            })
            ->update(['status' => 'completed']);

        // 2. Liberate machines back to 'available'
        // A machine stays in use while a checked-in booking runs (even when the student checked in
        // a few minutes before the start time), or while a confirmed booking is inside its slot.
        $activeMachineIds = Booking::query()
            ->whereDate('booking_date', $today)
            ->where('end_time', '>', $currentTime)
            ->where(function ($query) use ($currentTime) {
                $query->where('status', 'in_progress')
                    ->orWhere(function ($slot) use ($currentTime) {
                        $slot->where('status', 'confirmed')->where('start_time', '<=', $currentTime);
                    });
            })
            ->pluck('machine_id')
            ->toArray();

        $liberatedMachinesCount = Machine::query()
            ->where('status', 'in_use')
            ->whereNotIn('id', $activeMachineIds)
            ->update(['status' => 'available']);

        // 3. A machine with a running checked-in booking is in use (repairs a machine that was freed by mistake)
        $runningMachineIds = Booking::query()
            ->whereDate('booking_date', $today)
            ->where('status', 'in_progress')
            ->where('end_time', '>', $currentTime)
            ->pluck('machine_id')
            ->toArray();

        $reoccupiedMachinesCount = Machine::query()
            ->where('status', 'available')
            ->whereIn('id', $runningMachineIds)
            ->update(['status' => 'in_use']);

        if ($completedBookingsCount > 0 || $liberatedMachinesCount > 0 || $reoccupiedMachinesCount > 0) {
            AnalyticsCache::forget();
        }

        $this->info('Laundry statuses updated successfully.');
        $this->line("- Completed past bookings: {$completedBookingsCount}");
        $this->line("- Liberated machines to available: {$liberatedMachinesCount}");

        return Command::SUCCESS;
    }
}
