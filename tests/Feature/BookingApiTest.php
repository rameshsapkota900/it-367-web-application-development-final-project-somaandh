<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Machine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BookingApiTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private User $otherStudent;

    private User $staff;

    private User $admin;

    private Machine $machine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->student = User::factory()->student()->create();
        $this->otherStudent = User::factory()->student()->create();
        $this->staff = User::factory()->staff()->create();
        $this->admin = User::factory()->admin()->create();

        $this->machine = Machine::factory()->washer()->create(['status' => 'available']);
    }

    public function test_guest_cannot_access_bookings_api(): void
    {
        $this->getJson('/api/bookings')->assertUnauthorized();
        $this->postJson('/api/bookings', [])->assertUnauthorized();
    }

    public function test_student_can_only_see_their_own_bookings(): void
    {
        Sanctum::actingAs($this->student);

        // Create booking for this student
        Booking::factory()->create([
            'student_id' => $this->student->id,
            'machine_id' => $this->machine->id,
            'booking_date' => now()->addDay()->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
        ]);

        // Create booking for other student
        Booking::factory()->create([
            'student_id' => $this->otherStudent->id,
            'machine_id' => $this->machine->id,
            'booking_date' => now()->addDay()->toDateString(),
            'start_time' => '14:00:00',
            'end_time' => '15:00:00',
        ]);

        $response = $this->getJson('/api/bookings')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->assertEquals($this->student->id, $response->json('data.0.student_id'));
    }

    public function test_staff_and_admin_can_view_all_bookings(): void
    {
        Sanctum::actingAs($this->staff);

        Booking::factory()->create([
            'student_id' => $this->student->id,
            'machine_id' => $this->machine->id,
            'booking_date' => now()->addDay()->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
        ]);

        Booking::factory()->create([
            'student_id' => $this->otherStudent->id,
            'machine_id' => $this->machine->id,
            'booking_date' => now()->addDay()->toDateString(),
            'start_time' => '14:00:00',
            'end_time' => '15:00:00',
        ]);

        $this->getJson('/api/bookings')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_student_can_create_a_valid_booking(): void
    {
        Sanctum::actingAs($this->student);

        $payload = [
            'machine_id' => $this->machine->id,
            'booking_date' => now()->addDay()->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '10:00:00',
        ];

        $response = $this->postJson('/api/bookings', $payload)
            ->assertCreated()
            ->assertJsonPath('data.machine_id', $this->machine->id)
            ->assertJsonPath('data.student_id', $this->student->id)
            ->assertJsonPath('data.status', 'confirmed');

        $this->assertDatabaseHas('bookings', [
            'id' => $response->json('data.id'),
            'student_id' => $this->student->id,
            'machine_id' => $this->machine->id,
            'status' => 'confirmed',
        ]);
    }

    public function test_booking_validation_fails_with_invalid_payload(): void
    {
        Sanctum::actingAs($this->student);

        // Unknown machine, past date and a malformed start time
        $this->postJson('/api/bookings', [
            'machine_id' => 99999,
            'booking_date' => now()->subDay()->toDateString(),
            'start_time' => '25:99',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['machine_id', 'booking_date', 'start_time']);
    }

    public function test_br1_cannot_book_machine_under_maintenance(): void
    {
        Sanctum::actingAs($this->student);

        $maintenanceMachine = Machine::factory()->washer()->create(['status' => 'maintenance']);

        $payload = [
            'machine_id' => $maintenanceMachine->id,
            'booking_date' => now()->addDay()->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
        ];

        $this->postJson('/api/bookings', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['machine_id']);
    }

    public function test_br1_cannot_double_book_same_machine_and_time_slot(): void
    {
        Sanctum::actingAs($this->student);

        $bookingDate = now()->addDays(2)->toDateString();

        // First booking succeeds
        Booking::factory()->create([
            'student_id' => $this->otherStudent->id,
            'machine_id' => $this->machine->id,
            'booking_date' => $bookingDate,
            'start_time' => '14:00:00',
            'end_time' => '15:00:00',
            'status' => 'confirmed',
        ]);

        // Attempt second booking on the exact same machine, date, and start time
        $payload = [
            'machine_id' => $this->machine->id,
            'booking_date' => $bookingDate,
            'start_time' => '14:00:00',
            'end_time' => '15:00:00',
        ];

        $this->postJson('/api/bookings', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['start_time']);
    }

    public function test_br2_student_cannot_exceed_max_two_active_bookings_quota(): void
    {
        Sanctum::actingAs($this->student);

        $date1 = now()->addDays(2)->toDateString();
        $date2 = now()->addDays(3)->toDateString();
        $date3 = now()->addDays(4)->toDateString();

        // 1st active booking
        Booking::factory()->create([
            'student_id' => $this->student->id,
            'machine_id' => $this->machine->id,
            'booking_date' => $date1,
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
            'status' => 'confirmed',
        ]);

        // 2nd active booking
        Booking::factory()->create([
            'student_id' => $this->student->id,
            'machine_id' => $this->machine->id,
            'booking_date' => $date2,
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
            'status' => 'confirmed',
        ]);

        // 3rd booking attempt should be rejected by quota rule
        $payload = [
            'machine_id' => $this->machine->id,
            'booking_date' => $date3,
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
        ];

        $this->postJson('/api/bookings', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['student_id']);
    }

    public function test_student_cannot_view_someone_elses_booking(): void
    {
        Sanctum::actingAs($this->student);

        $booking = Booking::factory()->create([
            'student_id' => $this->otherStudent->id,
            'machine_id' => $this->machine->id,
        ]);

        $this->getJson("/api/bookings/{$booking->id}")->assertForbidden();
    }

    public function test_student_can_view_their_own_booking(): void
    {
        Sanctum::actingAs($this->student);

        $booking = Booking::factory()->create([
            'student_id' => $this->student->id,
            'machine_id' => $this->machine->id,
        ]);

        $this->getJson("/api/bookings/{$booking->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $booking->id);
    }

    public function test_student_can_cancel_booking_with_sufficient_lead_time(): void
    {
        Sanctum::actingAs($this->student);

        // Booking is tomorrow, more than 30 minutes in the future
        $booking = Booking::factory()->create([
            'student_id' => $this->student->id,
            'machine_id' => $this->machine->id,
            'booking_date' => now()->addDay()->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
            'status' => 'confirmed',
        ]);

        $this->patchJson("/api/bookings/{$booking->id}/cancel", [
            'cancellation_reason' => 'Class schedule changed',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancellation_reason', 'Class schedule changed');

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => 'cancelled',
            'cancellation_reason' => 'Class schedule changed',
        ]);
    }

    public function test_br2_cannot_cancel_booking_within_thirty_minute_cutoff(): void
    {
        Sanctum::actingAs($this->student);

        // Booking starting in 15 minutes from now
        $slotTime = now()->addMinutes(15);
        $booking = Booking::factory()->create([
            'student_id' => $this->student->id,
            'machine_id' => $this->machine->id,
            'booking_date' => $slotTime->toDateString(),
            'start_time' => $slotTime->format('H:i:s'),
            'end_time' => $slotTime->copy()->addHour()->format('H:i:s'),
            'status' => 'confirmed',
        ]);

        $this->patchJson("/api/bookings/{$booking->id}/cancel", [
            'cancellation_reason' => 'Last minute change',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status']);
    }

    public function test_student_cannot_cancel_someone_elses_booking(): void
    {
        Sanctum::actingAs($this->student);

        $booking = Booking::factory()->create([
            'student_id' => $this->otherStudent->id,
            'machine_id' => $this->machine->id,
            'booking_date' => now()->addDay()->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
            'status' => 'confirmed',
        ]);

        $this->patchJson("/api/bookings/{$booking->id}/cancel", [])
            ->assertForbidden();
    }

    public function test_admin_can_delete_booking_record(): void
    {
        Sanctum::actingAs($this->admin);

        $booking = Booking::factory()->create([
            'student_id' => $this->student->id,
            'machine_id' => $this->machine->id,
        ]);

        $this->deleteJson("/api/bookings/{$booking->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('bookings', ['id' => $booking->id]);
    }

    public function test_student_and_staff_cannot_delete_booking_record(): void
    {
        $booking = Booking::factory()->create([
            'student_id' => $this->student->id,
            'machine_id' => $this->machine->id,
        ]);

        Sanctum::actingAs($this->student);
        $this->deleteJson("/api/bookings/{$booking->id}")->assertForbidden();

        Sanctum::actingAs($this->staff);
        $this->deleteJson("/api/bookings/{$booking->id}")->assertForbidden();
    }

    public function test_can_retrieve_machine_booking_schedule(): void
    {
        Sanctum::actingAs($this->student);

        $date = now()->addDays(3)->toDateString();

        Booking::factory()->create([
            'student_id' => $this->student->id,
            'machine_id' => $this->machine->id,
            'booking_date' => $date,
            'start_time' => '09:00:00',
            'end_time' => '10:00:00',
        ]);

        Booking::factory()->create([
            'student_id' => $this->otherStudent->id,
            'machine_id' => $this->machine->id,
            'booking_date' => $date,
            'start_time' => '11:00:00',
            'end_time' => '12:00:00',
        ]);

        $this->getJson("/api/machines/{$this->machine->id}/bookings?booking_date={$date}")
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }
}
