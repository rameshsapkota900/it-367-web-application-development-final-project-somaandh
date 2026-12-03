<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Machine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UpdateLaundryStatusesCommandTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->student = User::factory()->student()->create();
    }

    public function test_past_bookings_are_transitioned_to_completed(): void
    {
        $machine = Machine::factory()->washer()->create();

        // 1. Past booking (yesterday)
        $pastBooking = Booking::factory()->create([
            'student_id' => $this->student->id,
            'machine_id' => $machine->id,
            'booking_date' => now()->subDay()->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
            'status' => 'confirmed',
        ]);

        // 2. Future booking (tomorrow)
        $futureBooking = Booking::factory()->create([
            'student_id' => $this->student->id,
            'machine_id' => $machine->id,
            'booking_date' => now()->addDay()->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
            'status' => 'confirmed',
        ]);

        $this->artisan('laundry:update-statuses')
            ->expectsOutputToContain('Laundry statuses updated successfully.')
            ->assertSuccessful();

        $this->assertEquals('completed', $pastBooking->fresh()->status);
        $this->assertEquals('confirmed', $futureBooking->fresh()->status);
    }

    public function test_in_use_machines_without_active_slots_are_liberated_to_available(): void
    {
        $machine = Machine::factory()->washer()->create([
            'status' => 'in_use',
        ]);

        // No active booking right now, so machine should be reset to available
        $this->artisan('laundry:update-statuses')
            ->assertSuccessful();

        $this->assertEquals('available', $machine->fresh()->status);
    }

    public function test_machines_with_active_in_progress_slots_remain_in_use(): void
    {
        // Fixed midday clock: "15 minutes ago" would wrap into yesterday just after midnight
        $this->travelTo(now()->setTime(12, 0));

        $machine = Machine::factory()->washer()->create([
            'status' => 'in_use',
        ]);

        // Booking active right now (started 15 mins ago, ends in 45 mins)
        Booking::factory()->create([
            'student_id' => $this->student->id,
            'machine_id' => $machine->id,
            'booking_date' => now()->toDateString(),
            'start_time' => now()->subMinutes(15)->format('H:i:s'),
            'end_time' => now()->addMinutes(45)->format('H:i:s'),
            'status' => 'in_progress',
        ]);

        $this->artisan('laundry:update-statuses')
            ->assertSuccessful();

        $this->assertEquals('in_use', $machine->fresh()->status);
    }

    public function test_maintenance_machines_are_never_liberated(): void
    {
        $machine = Machine::factory()->washer()->create([
            'status' => 'maintenance',
        ]);

        $this->artisan('laundry:update-statuses')
            ->assertSuccessful();

        $this->assertEquals('maintenance', $machine->fresh()->status);
    }

    public function test_a_machine_stays_in_use_when_the_student_checked_in_before_the_start_time(): void
    {
        // Checked in at 11:24 for an 11:30 booking: the window opens ten minutes early
        $this->travelTo(now()->setTime(11, 24));

        $machine = Machine::factory()->dryer()->create(['status' => 'in_use']);
        Booking::factory()->create([
            'student_id' => $this->student->id,
            'machine_id' => $machine->id,
            'booking_date' => now()->toDateString(),
            'start_time' => '11:30:00',
            'end_time' => '12:15:00',
            'status' => 'in_progress',
            'checked_in_at' => now(),
        ]);

        $this->artisan('laundry:update-statuses')->assertSuccessful();

        $this->assertEquals('in_use', $machine->fresh()->status, 'The machine is not freed before the checked-in booking ends');

        // ...and it is freed once the cycle is over
        $this->travelTo(now()->setTime(12, 16));
        $this->artisan('laundry:update-statuses')->assertSuccessful();

        $this->assertEquals('available', $machine->fresh()->status);
    }

    public function test_a_confirmed_booking_that_has_not_started_does_not_hold_the_machine(): void
    {
        $this->travelTo(now()->setTime(11, 24));

        $machine = Machine::factory()->dryer()->create(['status' => 'in_use']);
        Booking::factory()->create([
            'student_id' => $this->student->id,
            'machine_id' => $machine->id,
            'booking_date' => now()->toDateString(),
            'start_time' => '11:30:00',
            'end_time' => '12:15:00',
            'status' => 'confirmed',
        ]);

        $this->artisan('laundry:update-statuses')->assertSuccessful();

        $this->assertEquals('available', $machine->fresh()->status);
    }

    public function test_a_machine_wrongly_shown_as_available_during_a_checked_in_booking_is_set_back_to_in_use(): void
    {
        $this->travelTo(now()->setTime(11, 40));

        $machine = Machine::factory()->dryer()->create(['status' => 'available']);
        Booking::factory()->create([
            'student_id' => $this->student->id,
            'machine_id' => $machine->id,
            'booking_date' => now()->toDateString(),
            'start_time' => '11:30:00',
            'end_time' => '12:15:00',
            'status' => 'in_progress',
        ]);

        $this->artisan('laundry:update-statuses')->assertSuccessful();

        $this->assertEquals('in_use', $machine->fresh()->status);
    }
}
