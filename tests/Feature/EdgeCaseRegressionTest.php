<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Machine;
use App\Models\User;
use App\Notifications\BookingCancelledBySystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Sequences of valid actions that used to leave the data in a broken state.
 */
class EdgeCaseRegressionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staff;

    private User $student;

    private Machine $machine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->staff = User::factory()->staff()->create();
        $this->student = User::factory()->student()->create();
        $this->machine = Machine::factory()->washer()->create(['machine_number' => 'WM-07', 'cycle_minutes' => 30]);
    }

    private function booking(string $date, string $start, string $status = 'confirmed', ?User $student = null): Booking
    {
        return Booking::factory()->create([
            'student_id' => ($student ?? $this->student)->id,
            'machine_id' => $this->machine->id,
            'booking_date' => $date,
            'start_time' => $start,
            'end_time' => date('H:i:s', strtotime($start) + 1800),
            'status' => $status,
        ]);
    }

    public function test_deleting_a_machine_cancels_its_upcoming_bookings(): void
    {
        Notification::fake();
        $upcoming = $this->booking(now()->addDay()->toDateString(), '10:00:00');

        Sanctum::actingAs($this->admin);
        $this->deleteJson("/api/machines/{$this->machine->id}")->assertNoContent();

        $this->assertSame('cancelled_by_system', $upcoming->fresh()->status);
        Notification::assertSentTo($this->student, BookingCancelledBySystem::class);
    }

    public function test_booking_history_still_shows_a_deleted_machine(): void
    {
        $past = $this->booking(now()->subDays(3)->toDateString(), '10:00:00', 'completed');
        $this->machine->delete();

        Sanctum::actingAs($this->student);

        $this->getJson("/api/bookings/{$past->id}")
            ->assertOk()
            ->assertJsonPath('data.machine.machine_number', 'WM-07');

        $this->getJson('/api/bookings')
            ->assertOk()
            ->assertJsonPath('data.0.machine.machine_number', 'WM-07');
    }

    public function test_scheduled_jobs_survive_bookings_on_a_deleted_machine(): void
    {
        $this->booking(now()->toDateString(), now()->addMinutes(20)->startOfMinute()->format('H:i:s'));
        $this->booking(now()->subDay()->toDateString(), '10:00:00', 'in_progress');
        Machine::whereKey($this->machine->id)->update(['deleted_at' => now()]); // deleted directly, bypassing the API

        $this->artisan('bookings:send-reminders')->assertSuccessful();
        $this->artisan('bookings:detect-no-shows', ['--force' => true])->assertSuccessful();
        $this->artisan('laundry:update-statuses')->assertSuccessful();
    }

    public function test_reactivating_a_cancelled_booking_whose_slot_was_retaken_is_rejected(): void
    {
        $date = now()->addDays(2)->toDateString();
        $cancelled = $this->booking($date, '10:00:00', 'cancelled');
        $this->booking($date, '10:00:00', 'confirmed', User::factory()->student()->create());

        Sanctum::actingAs($this->staff);

        $this->patchJson("/api/bookings/{$cancelled->id}", ['status' => 'confirmed'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status']);

        $this->assertSame('cancelled', $cancelled->fresh()->status);
    }

    public function test_booking_a_deleted_machine_is_a_validation_error(): void
    {
        $this->machine->delete();
        Sanctum::actingAs($this->student);

        $this->postJson('/api/bookings', [
            'machine_id' => $this->machine->id,
            'booking_date' => now()->addDays(2)->toDateString(),
            'start_time' => '10:00',
        ])->assertStatus(422)->assertJsonValidationErrors(['machine_id']);
    }
}
