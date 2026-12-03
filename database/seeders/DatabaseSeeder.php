<?php

namespace Database\Seeders;

use App\Models\Machine;
use App\Models\OperatingHour;
use App\Models\Setting;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * A clean starting point: php artisan migrate:fresh --seed
     *
     * Only the accounts needed to try every role, the machines and the weekly
     * opening hours. No sample bookings, strikes, shifts or holidays: everything
     * else is created by using the app.
     *
     * Logins (local development only):
     * - Admin:     admin@aiu.edu    / password
     * - Staff:     staff@aiu.edu    / password
     * - Student 1: student@aiu.edu  / password
     * - Student 2: student2@aiu.edu / password
     *
     * In production (APP_ENV=production) only the admin account and the weekly
     * hours are created; the admin password comes from ADMIN_PASSWORD.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->seedProduction();

            return;
        }

        $accounts = [
            ['email' => 'admin@aiu.edu', 'name' => 'AIU Facilities Administrator', 'role' => 'admin'],
            ['email' => 'staff@aiu.edu', 'name' => 'Somchai (Laundry Attendant)', 'role' => 'staff'],
            ['email' => 'student@aiu.edu', 'name' => 'Alex Student', 'role' => 'student'],
            ['email' => 'student2@aiu.edu', 'name' => 'Sarah Dorm Resident', 'role' => 'student'],
        ];

        foreach ($accounts as $account) {
            User::firstOrCreate(
                ['email' => $account['email']],
                $account + ['password' => Hash::make('password')],
            );
        }

        // Washers and dryers. cycle_minutes is the wash/dry time: a booking lasts exactly one cycle
        $machines = [
            ['machine_number' => 'WM-01', 'machine_type' => 'washer', 'capacity_kg' => 12, 'price' => 30.00, 'cycle_minutes' => 30],
            ['machine_number' => 'WM-02', 'machine_type' => 'washer', 'capacity_kg' => 12, 'price' => 30.00, 'cycle_minutes' => 30],
            ['machine_number' => 'WM-03', 'machine_type' => 'washer', 'capacity_kg' => 15, 'price' => 40.00, 'cycle_minutes' => 40],
            ['machine_number' => 'WM-04', 'machine_type' => 'washer', 'capacity_kg' => 15, 'price' => 40.00, 'cycle_minutes' => 40],
            ['machine_number' => 'DR-01', 'machine_type' => 'dryer', 'capacity_kg' => 10, 'price' => 30.00, 'cycle_minutes' => 45],
            ['machine_number' => 'DR-02', 'machine_type' => 'dryer', 'capacity_kg' => 10, 'price' => 30.00, 'cycle_minutes' => 45],
            ['machine_number' => 'DR-03', 'machine_type' => 'dryer', 'capacity_kg' => 15, 'price' => 40.00, 'cycle_minutes' => 60],
            ['machine_number' => 'DR-04', 'machine_type' => 'dryer', 'capacity_kg' => 15, 'price' => 40.00, 'cycle_minutes' => 60],
        ];

        foreach ($machines as $machine) {
            Machine::firstOrCreate(['machine_number' => $machine['machine_number']], $machine + ['status' => 'available']);
        }

        $this->seedOperatingHours();
        $this->enableNoShowPolicy();
    }

    /**
     * Production: create only the admin account (password from ADMIN_PASSWORD)
     * and the weekly opening hours. No demo users, machines or bookings.
     */
    protected function seedProduction(): void
    {
        $config = config('laundry.admin');

        if (empty($config['password'])) {
            $this->command?->error('Set ADMIN_PASSWORD before seeding production. Nothing was created.');

            return;
        }

        $admin = User::firstOrCreate(
            ['email' => $config['email']],
            [
                'name' => $config['name'],
                'password' => Hash::make($config['password']),
                'role' => 'admin',
            ]
        );

        if (Hash::check('password', $admin->password)) {
            $admin->forceFill([
                'name' => $config['name'],
                'password' => Hash::make($config['password']),
                'role' => 'admin',
                'is_active' => true,
                'must_change_password' => false,
            ])->save();
        }

        User::query()
            ->whereIn('email', ['admin@aiu.edu', 'staff@aiu.edu', 'student@aiu.edu', 'student2@aiu.edu'])
            ->where('email', '!=', $config['email'])
            ->get()
            ->each(function (User $demoUser): void {
                if (Hash::check('password', $demoUser->password)) {
                    $demoUser->forceFill(['is_active' => false])->save();
                    $demoUser->tokens()->delete();
                }
            });

        $this->seedOperatingHours();
        $this->enableNoShowPolicy();
    }

    /**
     * Check-in with the QR code is live, so a booking nobody checks in to within the
     * window becomes a no-show with a warning (then a final warning, then a ban).
     * Only set when no admin has chosen a value yet: re-seeding never overrides the admin.
     */
    protected function enableNoShowPolicy(): void
    {
        Setting::firstOrCreate(['key' => 'no_show_policy_enabled'], ['value' => true]);
        app(SettingsService::class)->forget();
    }

    /**
     * Weekly Operating Hours: open 08:00 - 22:00; Sabbath closure Friday 19:00 - Saturday 19:00.
     * A booking's cycle must finish by closing time.
     */
    protected function seedOperatingHours(): void
    {
        $schedule = [
            'monday' => ['opening' => '08:00:00', 'closing' => '22:00:00', 'closed' => false],
            'tuesday' => ['opening' => '08:00:00', 'closing' => '22:00:00', 'closed' => false],
            'wednesday' => ['opening' => '08:00:00', 'closing' => '22:00:00', 'closed' => false],
            'thursday' => ['opening' => '08:00:00', 'closing' => '22:00:00', 'closed' => false],
            // Sabbath: the laundry closes Friday 19:00 and reopens Saturday 19:00
            'friday' => ['opening' => '08:00:00', 'closing' => '19:00:00', 'closed' => false],
            'saturday' => ['opening' => '19:00:00', 'closing' => '22:00:00', 'closed' => false],
            'sunday' => ['opening' => '08:00:00', 'closing' => '22:00:00', 'closed' => false],
        ];

        foreach ($schedule as $day => $times) {
            OperatingHour::firstOrCreate(
                ['day_of_week' => $day],
                [
                    'opening_time' => $times['opening'],
                    'closing_time' => $times['closing'],
                    'is_closed' => $times['closed'],
                ]
            );
        }
    }
}
