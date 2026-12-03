<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttendanceApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staff;

    private User $otherStaff;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->staff = User::factory()->staff()->create();
        $this->otherStaff = User::factory()->staff()->create();
        $this->student = User::factory()->student()->create();
    }

    public function test_guest_cannot_access_attendance_api(): void
    {
        $this->getJson('/api/attendance')->assertUnauthorized();
        $this->getJson('/api/attendance/current')->assertUnauthorized();
        $this->postJson('/api/attendance/clock-in', [])->assertUnauthorized();
        $this->postJson('/api/attendance/clock-out', [])->assertUnauthorized();
    }

    public function test_student_cannot_access_attendance_endpoints(): void
    {
        Sanctum::actingAs($this->student);

        $this->getJson('/api/attendance')->assertForbidden();
        $this->getJson('/api/attendance/current')->assertForbidden();
        $this->postJson('/api/attendance/clock-in', [])->assertForbidden();
        $this->postJson('/api/attendance/clock-out', [])->assertForbidden();
    }

    public function test_staff_can_clock_in_to_start_shift(): void
    {
        Sanctum::actingAs($this->staff);

        $response = $this->postJson('/api/attendance/clock-in')
            ->assertCreated()
            ->assertJsonPath('data.staff_id', $this->staff->id)
            ->assertJsonPath('data.is_open', true)
            ->assertJsonPath('data.clock_out', null);

        $this->assertDatabaseHas('attendance_records', [
            'id' => $response->json('data.id'),
            'staff_id' => $this->staff->id,
            'clock_out' => null,
        ]);
    }

    public function test_staff_cannot_clock_in_twice_without_clocking_out(): void
    {
        Sanctum::actingAs($this->staff);

        // First clock-in
        AttendanceRecord::factory()->create([
            'staff_id' => $this->staff->id,
            'clock_in' => now()->subHours(2),
            'clock_out' => null,
            'duration_seconds' => null,
        ]);

        // Second clock-in should be rejected
        $this->postJson('/api/attendance/clock-in')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['attendance']);
    }

    public function test_staff_can_view_current_active_shift(): void
    {
        Sanctum::actingAs($this->staff);

        // Case 1: No active shift
        $this->getJson('/api/attendance/current')
            ->assertOk()
            ->assertJsonPath('has_active_shift', false)
            ->assertJsonPath('shift', null);

        // Case 2: Clock in and check again
        $shift = AttendanceRecord::factory()->create([
            'staff_id' => $this->staff->id,
            'clock_in' => now()->subHour(),
            'clock_out' => null,
            'duration_seconds' => null,
        ]);

        $this->getJson('/api/attendance/current')
            ->assertOk()
            ->assertJsonPath('has_active_shift', true)
            ->assertJsonPath('shift.id', $shift->id)
            ->assertJsonPath('shift.is_open', true);
    }

    public function test_staff_can_clock_out_calculating_total_hours(): void
    {
        Sanctum::actingAs($this->staff);

        // Simulate shift started 3 hours ago
        $shift = AttendanceRecord::factory()->create([
            'staff_id' => $this->staff->id,
            'clock_in' => now()->subHours(3),
            'clock_out' => null,
            'duration_seconds' => null,
        ]);

        $response = $this->postJson('/api/attendance/clock-out')
            ->assertOk()
            ->assertJsonPath('data.id', $shift->id)
            ->assertJsonPath('data.is_open', false);

        $this->assertNotNull($response->json('data.clock_out'));
        $this->assertGreaterThan(0, $response->json('data.total_hours'));

        $this->assertDatabaseHas('attendance_records', [
            'id' => $shift->id,
            'staff_id' => $this->staff->id,
        ]);
    }

    public function test_clock_out_records_exact_seconds_and_returns_rounded_hours(): void
    {
        Sanctum::actingAs($this->staff);
        $clockIn = now()->startOfDay()->setTime(8, 0, 0);

        $this->travelTo($clockIn);
        $this->postJson('/api/attendance/clock-in')->assertCreated();

        $this->travelTo($clockIn->copy()->addSeconds(3661));
        $response = $this->postJson('/api/attendance/clock-out')
            ->assertOk()
            ->assertJsonPath('data.duration_seconds', 3661)
            ->assertJsonPath('data.total_hours', 1.02);

        $this->assertDatabaseHas('attendance_records', [
            'id' => $response->json('data.id'),
            'duration_seconds' => 3661,
        ]);
    }

    public function test_staff_cannot_clock_out_without_active_shift(): void
    {
        Sanctum::actingAs($this->staff);

        // No open shift exists
        $this->postJson('/api/attendance/clock-out')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['attendance']);
    }

    public function test_staff_only_sees_their_own_attendance_records(): void
    {
        Sanctum::actingAs($this->staff);

        // Shift for this staff
        AttendanceRecord::factory()->create([
            'staff_id' => $this->staff->id,
            'clock_in' => now()->subDays(2),
            'clock_out' => now()->subDays(2)->addHours(4),
            'duration_seconds' => 14400,
        ]);

        // Shift for another staff member
        AttendanceRecord::factory()->create([
            'staff_id' => $this->otherStaff->id,
            'clock_in' => now()->subDay(),
            'clock_out' => now()->subDay()->addHours(6),
            'duration_seconds' => 21600,
        ]);

        $response = $this->getJson('/api/attendance')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->assertEquals($this->staff->id, $response->json('data.0.staff_id'));
    }

    public function test_admin_can_view_all_staff_attendance_records(): void
    {
        Sanctum::actingAs($this->admin);

        AttendanceRecord::factory()->create([
            'staff_id' => $this->staff->id,
            'clock_in' => now()->subDays(2),
            'clock_out' => now()->subDays(2)->addHours(4),
            'duration_seconds' => 14400,
        ]);

        AttendanceRecord::factory()->create([
            'staff_id' => $this->otherStaff->id,
            'clock_in' => now()->subDay(),
            'clock_out' => now()->subDay()->addHours(6),
            'duration_seconds' => 21600,
        ]);

        $this->getJson('/api/attendance')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        // Filter by specific staff ID
        $this->getJson("/api/attendance?staff_id={$this->otherStaff->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.staff_id', $this->otherStaff->id);
    }
}
