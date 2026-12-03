<?php

namespace Tests\Feature;

use App\Models\Machine;
use App\Models\OperatingHour;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Production seeding creates only the admin (password from ADMIN_PASSWORD)
 * and the weekly hours: no demo users, machines or bookings.
 */
class ProductionSeederTest extends TestCase
{
    use RefreshDatabase;

    private function seedAsProduction(?string $password, string $email = 'boss@aiu.edu'): void
    {
        $this->app['env'] = 'production';
        config(['laundry.admin.email' => $email, 'laundry.admin.password' => $password]);

        $this->app->make(DatabaseSeeder::class)->run();
    }

    public function test_production_seed_creates_only_the_admin_and_hours(): void
    {
        $this->seedAsProduction('Prod-Secret-2026');

        $this->assertSame(1, User::count());
        $admin = User::first();
        $this->assertSame('admin', $admin->role);
        $this->assertSame('boss@aiu.edu', $admin->email);
        $this->assertTrue(Hash::check('Prod-Secret-2026', $admin->password));

        $this->assertSame(0, Machine::count());
        $this->assertSame(7, OperatingHour::count());
        $this->assertSame('19:00:00', OperatingHour::where('day_of_week', 'friday')->value('closing_time'));
    }

    public function test_production_seed_refuses_to_run_without_an_admin_password(): void
    {
        $this->seedAsProduction(null);

        $this->assertSame(0, User::count());
    }

    public function test_production_seed_secures_default_demo_accounts_in_an_existing_database(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin@aiu.edu',
            'role' => 'admin',
            'password' => 'password',
        ]);
        $staff = User::factory()->create([
            'email' => 'staff@aiu.edu',
            'role' => 'staff',
            'password' => 'password',
        ]);
        $student = User::factory()->create([
            'email' => 'student@aiu.edu',
            'role' => 'student',
            'password' => 'password',
        ]);
        $student->createToken('existing-demo-token');

        $this->seedAsProduction('Production-Only-Password', 'admin@aiu.edu');

        $admin->refresh();
        $staff->refresh();
        $student->refresh();

        $this->assertTrue($admin->is_active);
        $this->assertTrue(Hash::check('Production-Only-Password', $admin->password));
        $this->assertFalse($staff->is_active);
        $this->assertFalse($student->is_active);
        $this->assertSame(0, $student->tokens()->count());
    }
}
