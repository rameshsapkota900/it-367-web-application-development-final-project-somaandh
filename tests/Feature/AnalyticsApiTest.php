<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Machine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AnalyticsApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staff;

    private User $student;

    private Machine $washer;

    private Machine $dryer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->staff = User::factory()->staff()->create();
        $this->student = User::factory()->student()->create();

        $this->washer = Machine::factory()->washer()->create(['price' => 50.00, 'status' => 'available']);
        $this->dryer = Machine::factory()->dryer()->create(['price' => 40.00, 'status' => 'available']);
    }

    public function test_guest_cannot_access_analytics_endpoint(): void
    {
        $this->getJson('/api/dashboard/summary')->assertUnauthorized();
    }

    public function test_student_cannot_access_analytics_endpoint(): void
    {
        Sanctum::actingAs($this->student);

        $this->getJson('/api/dashboard/summary')->assertForbidden();
    }

    public function test_staff_and_admin_can_retrieve_analytics_report(): void
    {
        Sanctum::actingAs($this->staff);

        // Seed some bookings
        Booking::factory()->create([
            'student_id' => $this->student->id,
            'machine_id' => $this->washer->id,
            'booking_date' => now()->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
            'status' => 'confirmed',
        ]);

        Booking::factory()->create([
            'student_id' => $this->student->id,
            'machine_id' => $this->dryer->id,
            'booking_date' => now()->subDay()->toDateString(),
            'start_time' => '14:00:00',
            'end_time' => '15:00:00',
            'status' => 'completed',
        ]);

        $response = $this->getJson('/api/dashboard/summary')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'summary' => [
                        'total_bookings',
                        'total_machines',
                        'available_machines',
                        'total_students',
                        'estimated_revenue',
                        'utilization_rate_percentage',
                    ],
                    'machine_status_breakdown' => [
                        'available',
                        'in_use',
                        'maintenance',
                    ],
                    'machine_type_demand' => [
                        'washer',
                        'dryer',
                    ],
                    'booking_status_distribution',
                    'daily_trend',
                    'generated_at',
                ],
            ]);

        $this->assertEquals(2, $response->json('data.summary.total_bookings'));
        $this->assertEquals(2, $response->json('data.summary.total_machines'));
        $this->assertEquals(90.00, (float) $response->json('data.summary.estimated_revenue'));
        $this->assertCount(7, $response->json('data.daily_trend'));
    }

    public function test_analytics_results_are_cached_and_refreshed_with_flag(): void
    {
        Sanctum::actingAs($this->admin);

        Cache::flush();

        // Initial request warms cache
        $firstResponse = $this->getJson('/api/dashboard/summary')
            ->assertOk();

        $cachedTimestamp = $firstResponse->json('data.generated_at');
        $this->assertNotNull($cachedTimestamp);

        // Subsequent call returns identical cached payload
        $secondResponse = $this->getJson('/api/dashboard/summary')
            ->assertOk();

        $this->assertEquals($cachedTimestamp, $secondResponse->json('data.generated_at'));

        // Query with ?refresh=1 purges cache and produces a new generation timestamp
        $refreshResponse = $this->getJson('/api/dashboard/summary?refresh=1')
            ->assertOk();

        $this->assertNotNull($refreshResponse->json('data.generated_at'));
    }
}
