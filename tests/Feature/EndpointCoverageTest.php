<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Booking;
use App\Models\Machine;
use App\Models\SpecialClosure;
use App\Models\Strike;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Notifications\BanLifted;
use App\Notifications\BookingBanIssued;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Success-path tests for the endpoints no other test calls successfully,
 * so every API route has at least one passing 2xx test.
 */
class EndpointCoverageTest extends TestCase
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
        $this->student = User::factory()->student()->create(['name' => 'Mali Student']);
        $this->machine = Machine::factory()->washer()->create(['cycle_minutes' => 30]);
    }

    private function futureBooking(): Booking
    {
        return Booking::factory()->create([
            'student_id' => $this->student->id,
            'machine_id' => $this->machine->id,
            'booking_date' => now()->addDays(2)->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '10:30:00',
            'status' => 'confirmed',
        ]);
    }

    public function test_admin_views_a_staff_profile_with_shifts_and_hours(): void
    {
        AttendanceRecord::create(['staff_id' => $this->staff->id, 'clock_in' => now()->startOfMonth()->addHours(8), 'clock_out' => now()->startOfMonth()->addHours(11), 'duration_seconds' => 10800]);

        Sanctum::actingAs($this->admin);

        $this->getJson("/api/admin/staff/{$this->staff->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $this->staff->id)
            ->assertJsonCount(1, 'data.recent_shifts')
            ->assertJsonPath('data.hours_this_month', 3)
            ->assertJsonPath('data.is_clocked_in', false);
    }

    public function test_admin_edits_deletes_restores_and_reactivates_a_student(): void
    {
        Sanctum::actingAs($this->admin);

        $this->patchJson("/api/admin/students/{$this->student->id}", ['phone' => '0899999999', 'name' => 'Renamed Student'])
            ->assertOk()
            ->assertJsonPath('data.phone', '0899999999')
            ->assertJsonPath('data.name', 'Renamed Student');

        $this->putJson("/api/admin/students/{$this->student->id}", ['email' => $this->staff->email])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->deleteJson("/api/admin/students/{$this->student->id}")->assertNoContent();
        $this->assertSoftDeleted('users', ['id' => $this->student->id]);

        $this->patchJson("/api/admin/students/{$this->student->id}/restore")->assertOk();
        $this->assertNotSoftDeleted('users', ['id' => $this->student->id]);

        $this->patchJson("/api/admin/students/{$this->student->id}/deactivate")->assertOk()->assertJsonPath('data.is_active', false);
        $this->patchJson("/api/admin/students/{$this->student->id}/activate")->assertOk()->assertJsonPath('data.is_active', true);
    }

    public function test_admin_bans_and_unbans_a_student(): void
    {
        Notification::fake();
        $booking = $this->futureBooking();
        Sanctum::actingAs($this->admin);

        $this->postJson("/api/admin/students/{$this->student->id}/ban", [])->assertStatus(422)->assertJsonValidationErrors(['days', 'reason']);

        $this->postJson("/api/admin/students/{$this->student->id}/ban", ['days' => 3, 'reason' => 'Left laundry in machines repeatedly'])
            ->assertOk()
            ->assertJsonPath('data.is_banned', true)
            ->assertJsonPath('data.ban_reason', 'Left laundry in machines repeatedly');

        $this->assertSame('cancelled_by_system', $booking->fresh()->status);
        Notification::assertSentTo($this->student, BookingBanIssued::class);

        $this->postJson("/api/admin/students/{$this->student->id}/unban")
            ->assertOk()
            ->assertJsonPath('data.is_banned', false);
        Notification::assertSentTo($this->student, BanLifted::class);

        // A staff account cannot be banned through the student routes
        $this->postJson("/api/admin/students/{$this->staff->id}/ban", ['days' => 1, 'reason' => 'x'])->assertForbidden();
    }

    public function test_staff_update_a_booking_status(): void
    {
        $booking = $this->futureBooking();

        Sanctum::actingAs($this->student);
        $this->putJson("/api/bookings/{$booking->id}", ['status' => 'completed'])->assertForbidden();

        Sanctum::actingAs($this->staff);
        $this->putJson("/api/bookings/{$booking->id}", ['status' => 'not-a-status'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status']);

        $this->patchJson("/api/bookings/{$booking->id}", ['status' => 'completed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.student.id', $this->student->id);
    }

    public function test_staff_see_which_bookings_an_existing_closure_affects(): void
    {
        $booking = $this->futureBooking();
        $day = Carbon::parse($booking->booking_date);
        $closure = SpecialClosure::create([
            'closure_name' => 'Pipe repair',
            'reason' => 'Water off in the building',
            'type' => 'maintenance',
            'start_day' => $day->toDateString(),
            'start_time' => '09:00:00',
            'end_day' => $day->toDateString(),
            'end_time' => '12:00:00',
        ]);

        Sanctum::actingAs($this->staff);

        $this->getJson("/api/special-closures/{$closure->id}/affected-bookings")
            ->assertOk()
            ->assertJsonPath('data.count', 1)
            ->assertJsonPath('data.bookings.0.id', $booking->id)
            ->assertJsonPath('data.students.0.name', 'Mali Student');
    }

    public function test_staff_list_strikes_with_filters(): void
    {
        Strike::factory()->create(['user_id' => $this->student->id]);
        Strike::factory()->expired()->create(['user_id' => $this->student->id]);
        Strike::factory()->create();

        Sanctum::actingAs($this->student);
        $this->getJson('/api/strikes')->assertForbidden();

        Sanctum::actingAs($this->staff);
        $this->getJson('/api/strikes')->assertOk()->assertJsonCount(3, 'data');
        $this->getJson("/api/strikes?user_id={$this->student->id}")->assertOk()->assertJsonCount(2, 'data');
        $this->getJson("/api/strikes?user_id={$this->student->id}&state=active")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.state', 'active');
    }

    public function test_staff_look_up_active_students_for_a_walk_in(): void
    {
        User::factory()->student()->deactivated()->create(['name' => 'Mali Inactive']);

        Sanctum::actingAs($this->student);
        $this->getJson('/api/students/lookup?search=mali')->assertForbidden();

        Sanctum::actingAs($this->staff);
        $this->getJson('/api/students/lookup?search=m')->assertStatus(422)->assertJsonValidationErrors(['search']);
        $this->getJson('/api/students/lookup?search=mali')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->student->id)
            ->assertJsonMissingPath('data.0.role');
    }

    public function test_student_leaves_the_waitlist_but_not_someone_elses(): void
    {
        $mine = WaitlistEntry::factory()->create(['user_id' => $this->student->id]);
        $theirs = WaitlistEntry::factory()->create();

        Sanctum::actingAs($this->student);

        $this->deleteJson("/api/waitlist/{$theirs->id}")->assertForbidden();
        $this->deleteJson("/api/waitlist/{$mine->id}")->assertNoContent();

        $this->assertModelMissing($mine);
        $this->assertModelExists($theirs);
    }
}
