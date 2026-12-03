<?php

namespace Tests\Feature;

use App\Models\Machine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MachineApiTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private User $staff;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->student = User::factory()->student()->create();
        $this->staff = User::factory()->staff()->create();
        $this->admin = User::factory()->admin()->create();
    }

    public function test_guest_cannot_access_machines_api(): void
    {
        $this->getJson('/api/machines')->assertUnauthorized();
        $this->postJson('/api/machines', [])->assertUnauthorized();
    }

    public function test_index_lists_machines_with_filters_and_pagination(): void
    {
        Sanctum::actingAs($this->student);

        Machine::factory()->count(2)->washer()->create(['status' => 'available']);
        Machine::factory()->dryer()->create(['status' => 'available']);
        Machine::factory()->washer()->create(['status' => 'maintenance']);

        // Filter by washer and available
        $response = $this->getJson('/api/machines?machine_type=washer&status=available')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure([
                'data' => [
                    ['id', 'machine_number', 'machine_type', 'capacity_kg', 'price', 'status', 'is_available'],
                ],
                'links',
                'meta',
            ]);

        $this->assertEquals('washer', $response->json('data.0.machine_type'));
        $this->assertEquals('available', $response->json('data.0.status'));
    }

    public function test_index_searches_machines_by_code(): void
    {
        Sanctum::actingAs($this->student);

        Machine::factory()->create(['machine_number' => 'WM-SPECIAL-99']);
        Machine::factory()->create(['machine_number' => 'DR-NORMAL-01']);

        $this->getJson('/api/machines?search=SPECIAL')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.machine_number', 'WM-SPECIAL-99');
    }

    public function test_admin_can_create_a_machine(): void
    {
        Sanctum::actingAs($this->admin);

        $payload = [
            'machine_number' => 'WM-NEW-01',
            'machine_type' => 'washer',
            'capacity_kg' => 12,
            'price' => 35.00,
            'cycle_minutes' => 30,
            'status' => 'available',
        ];

        $this->postJson('/api/machines', $payload)
            ->assertCreated()
            ->assertJsonPath('data.machine_number', 'WM-NEW-01')
            ->assertJsonPath('data.capacity_kg', 12)
            ->assertJsonPath('data.cycle_minutes', 30);

        $this->assertDatabaseHas('machines', ['machine_number' => 'WM-NEW-01', 'cycle_minutes' => 30]);
    }

    public function test_student_and_staff_cannot_create_a_machine(): void
    {
        $payload = [
            'machine_number' => 'WM-ILLEGAL',
            'machine_type' => 'washer',
            'capacity_kg' => 10,
            'price' => 20.00,
            'cycle_minutes' => 30,
        ];

        // Student attempt -> 403
        Sanctum::actingAs($this->student);
        $this->postJson('/api/machines', $payload)->assertForbidden();

        // Staff attempt -> 403 (only admin creates)
        Sanctum::actingAs($this->staff);
        $this->postJson('/api/machines', $payload)->assertForbidden();
    }

    public function test_store_machine_validates_input(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/machines', [
            'machine_number' => '',
            'machine_type' => 'invalid_type',
            'capacity_kg' => -5,
            'price' => 'not_a_number',
            'cycle_minutes' => 7,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['machine_number', 'machine_type', 'capacity_kg', 'price', 'cycle_minutes']);
    }

    public function test_cycle_minutes_is_required_and_must_be_10_to_180_in_steps_of_5(): void
    {
        Sanctum::actingAs($this->admin);

        $base = ['machine_number' => 'WM-77', 'machine_type' => 'washer', 'capacity_kg' => 12, 'price' => 30];

        $this->postJson('/api/machines', $base)->assertUnprocessable()->assertJsonValidationErrors(['cycle_minutes']);
        $this->postJson('/api/machines', $base + ['cycle_minutes' => 5])->assertUnprocessable()->assertJsonValidationErrors(['cycle_minutes']);
        $this->postJson('/api/machines', $base + ['cycle_minutes' => 200])->assertUnprocessable()->assertJsonValidationErrors(['cycle_minutes']);
        $this->postJson('/api/machines', $base + ['cycle_minutes' => 33])->assertUnprocessable()->assertJsonValidationErrors(['cycle_minutes']);
        $this->postJson('/api/machines', $base + ['cycle_minutes' => 45])->assertCreated()->assertJsonPath('data.cycle_minutes', 45);
    }

    public function test_admin_can_change_a_machines_cycle_time(): void
    {
        Sanctum::actingAs($this->admin);

        $machine = Machine::factory()->washer()->create(['cycle_minutes' => 30]);

        $this->putJson("/api/machines/{$machine->id}", ['cycle_minutes' => 40])
            ->assertOk()
            ->assertJsonPath('data.cycle_minutes', 40);
    }

    public function test_show_returns_machine_details(): void
    {
        Sanctum::actingAs($this->student);

        $machine = Machine::factory()->create(['machine_number' => 'WM-SHOW-01']);

        $this->getJson("/api/machines/{$machine->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $machine->id)
            ->assertJsonPath('data.machine_number', 'WM-SHOW-01');
    }

    public function test_missing_machine_returns_404(): void
    {
        Sanctum::actingAs($this->student);

        $this->getJson('/api/machines/99999')->assertNotFound();
    }

    public function test_staff_and_admin_can_update_machine_status(): void
    {
        $machine = Machine::factory()->create(['status' => 'available']);

        // Staff updates status to maintenance
        Sanctum::actingAs($this->staff);
        $this->patchJson("/api/machines/{$machine->id}", ['status' => 'maintenance'])
            ->assertOk()
            ->assertJsonPath('data.status', 'maintenance');

        $this->assertDatabaseHas('machines', [
            'id' => $machine->id,
            'status' => 'maintenance',
        ]);

        // Admin updates status back to available
        Sanctum::actingAs($this->admin);
        $this->patchJson("/api/machines/{$machine->id}", ['status' => 'available'])
            ->assertOk()
            ->assertJsonPath('data.status', 'available');
    }

    public function test_student_cannot_update_machine(): void
    {
        Sanctum::actingAs($this->student);

        $machine = Machine::factory()->create(['status' => 'available']);

        $this->patchJson("/api/machines/{$machine->id}", ['status' => 'maintenance'])
            ->assertForbidden();
    }

    public function test_admin_can_soft_delete_machine(): void
    {
        Sanctum::actingAs($this->admin);

        $machine = Machine::factory()->create();

        $this->deleteJson("/api/machines/{$machine->id}")
            ->assertNoContent();

        $this->assertSoftDeleted('machines', ['id' => $machine->id]);
    }

    public function test_student_and_staff_cannot_delete_machine(): void
    {
        $machine = Machine::factory()->create();

        // Student attempt -> 403
        Sanctum::actingAs($this->student);
        $this->deleteJson("/api/machines/{$machine->id}")->assertForbidden();

        // Staff attempt -> 403
        Sanctum::actingAs($this->staff);
        $this->deleteJson("/api/machines/{$machine->id}")->assertForbidden();

        // Still exists in DB
        $this->assertDatabaseHas('machines', ['id' => $machine->id]);
    }
}
