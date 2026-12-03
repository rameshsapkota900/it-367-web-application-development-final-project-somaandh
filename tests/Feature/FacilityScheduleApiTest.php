<?php

namespace Tests\Feature;

use App\Models\OperatingHour;
use App\Models\SpecialClosure;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FacilityScheduleApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staff;

    private User $student;

    private OperatingHour $mondayHours;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->staff = User::factory()->staff()->create();
        $this->student = User::factory()->student()->create();

        $this->mondayHours = OperatingHour::factory()->create([
            'day_of_week' => 'Monday',
            'opening_time' => '07:00:00',
            'closing_time' => '22:00:00',
            'is_closed' => false,
        ]);
    }

    public function test_guest_and_student_can_view_operating_hours(): void
    {
        // Unauthenticated guest
        $this->getJson('/api/operating-hours')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'day_of_week', 'opening_time', 'closing_time', 'is_closed']]]);

        // Authenticated student
        Sanctum::actingAs($this->student);
        $this->getJson('/api/operating-hours')
            ->assertOk()
            ->assertJsonPath('data.0.day_of_week', 'Monday');
    }

    public function test_guest_and_student_can_view_special_closures(): void
    {
        SpecialClosure::factory()->create([
            'closure_name' => 'Songkran Festival',
            'start_day' => '2026-04-13',
            'end_day' => '2026-04-15',
        ]);

        // Unauthenticated guest
        $this->getJson('/api/special-closures')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.closure_name', 'Songkran Festival');

        // Authenticated student
        Sanctum::actingAs($this->student);
        $this->getJson('/api/special-closures')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_student_cannot_update_operating_hours(): void
    {
        Sanctum::actingAs($this->student);

        $this->putJson("/api/operating-hours/{$this->mondayHours->id}", [
            'opening_time' => '08:00:00',
            'closing_time' => '20:00:00',
            'is_closed' => false,
        ])->assertForbidden();
    }

    public function test_staff_and_admin_can_update_operating_hours(): void
    {
        Sanctum::actingAs($this->staff);

        $this->putJson("/api/operating-hours/{$this->mondayHours->id}", [
            'opening_time' => '08:00:00',
            'closing_time' => '23:00:00',
            'is_closed' => false,
        ])
            ->assertOk()
            ->assertJsonPath('data.opening_time', '08:00:00')
            ->assertJsonPath('data.closing_time', '23:00:00');

        $this->assertDatabaseHas('operating_hours', [
            'id' => $this->mondayHours->id,
            'opening_time' => '08:00:00',
            'closing_time' => '23:00:00',
        ]);
    }

    public function test_student_cannot_create_or_delete_special_closures(): void
    {
        Sanctum::actingAs($this->student);

        $this->postJson('/api/special-closures', [
            'closure_name' => 'Unauthorized Closure',
            'start_day' => '2026-12-25',
            'start_time' => '00:00:00',
            'end_day' => '2026-12-25',
            'end_time' => '23:59:59',
        ])->assertForbidden();

        $closure = SpecialClosure::factory()->create();
        $this->deleteJson("/api/special-closures/{$closure->id}")->assertForbidden();
    }

    public function test_staff_and_admin_can_create_special_closure(): void
    {
        Sanctum::actingAs($this->admin);

        $response = $this->postJson('/api/special-closures', [
            'closure_name' => 'Annual Facility Maintenance',
            // Relative dates: a closure must end in the future
            'start_day' => now()->addDays(10)->toDateString(),
            'start_time' => '08:00:00',
            'end_day' => now()->addDays(12)->toDateString(),
            'end_time' => '18:00:00',
            'is_recurring' => false,
        ])
            ->assertCreated()
            ->assertJsonPath('data.closure_name', 'Annual Facility Maintenance');

        $this->assertDatabaseHas('special_closures', [
            'id' => $response->json('data.id'),
            'closure_name' => 'Annual Facility Maintenance',
        ]);
    }

    public function test_special_closure_validation_fails_with_invalid_dates(): void
    {
        Sanctum::actingAs($this->admin);

        // end_day before start_day
        $this->postJson('/api/special-closures', [
            'closure_name' => 'Invalid Date Range',
            'start_day' => '2026-12-05',
            'start_time' => '08:00:00',
            'end_day' => '2026-12-01',
            'end_time' => '18:00:00',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['end_day']);
    }

    public function test_staff_and_admin_can_delete_special_closure(): void
    {
        Sanctum::actingAs($this->staff);

        $closure = SpecialClosure::factory()->create([
            'closure_name' => 'Temporary Maintenance',
        ]);

        $this->deleteJson("/api/special-closures/{$closure->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('special_closures', ['id' => $closure->id]);
    }
}
