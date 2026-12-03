<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Machine;
use App\Models\MachineIssue;
use App\Models\OperatingHour;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Notifications\BookingCancelledBySystem;
use App\Notifications\BookingReminder;
use App\Notifications\LaundryFinished;
use App\Notifications\MachineIssueReported;
use App\Notifications\WaitlistSlotAvailable;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Phases 4–5: notifications, reminders, walk-ins, waitlist, maintenance
 * auto-cancel, issue reports, settings, reports and the live boards.
 */
class OperationsAndNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private User $staff;

    private User $admin;

    private Machine $washer;

    private Carbon $day;

    protected function setUp(): void
    {
        parent::setUp();

        $this->student = User::factory()->student()->create();
        $this->staff = User::factory()->staff()->create();
        $this->admin = User::factory()->admin()->create();
        $this->washer = Machine::factory()->washer()->create(['machine_number' => 'WM-01', 'cycle_minutes' => 30, 'status' => 'available']);
        $this->day = now()->next(Carbon::WEDNESDAY)->startOfDay();
    }

    private function bookingAt(string $start, ?User $student = null, string $status = 'confirmed'): Booking
    {
        $startAt = $this->day->copy()->setTimeFromTimeString($start);

        return Booking::factory()->create([
            'student_id' => ($student ?? $this->student)->id,
            'machine_id' => $this->washer->id,
            'booking_date' => $this->day->toDateString(),
            'start_time' => $startAt->format('H:i:s'),
            'end_time' => $startAt->copy()->addMinutes(30)->format('H:i:s'),
            'status' => $status,
        ]);
    }

    public function test_booking_creates_an_in_app_notification_that_can_be_read(): void
    {
        Sanctum::actingAs($this->student);

        $this->postJson('/api/bookings', [
            'machine_id' => $this->washer->id,
            'booking_date' => $this->day->toDateString(),
            'start_time' => '10:00',
        ])->assertCreated();

        $id = $this->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('meta.unread_count', 1)
            ->assertJsonPath('data.0.type', 'booking_confirmed')
            ->assertJsonPath('data.0.title', 'Booking confirmed')
            ->json('data.0.id');

        $this->patchJson("/api/notifications/{$id}/read")->assertOk()->assertJsonPath('data.is_read', true);
        $this->getJson('/api/notifications?unread=1')->assertOk()->assertJsonCount(0, 'data');

        // Another user cannot read it
        Sanctum::actingAs($this->staff);
        $this->patchJson("/api/notifications/{$id}/read")->assertNotFound();
    }

    public function test_read_all_marks_every_notification(): void
    {
        $this->student->notify(new BookingReminder($this->bookingAt('10:00')));
        $this->student->notify(new BookingReminder($this->bookingAt('11:00')));
        Sanctum::actingAs($this->student);

        $this->postJson('/api/notifications/read-all')->assertOk()->assertJsonPath('updated', 2);
        $this->getJson('/api/notifications')->assertJsonPath('meta.unread_count', 0);
    }

    public function test_reminders_are_sent_once_and_laundry_finished_after_the_cycle(): void
    {
        Notification::fake();
        $booking = $this->bookingAt('10:00');

        $this->travelTo($this->day->copy()->setTime(9, 40));
        $this->artisan('bookings:send-reminders')->assertSuccessful();
        $this->artisan('bookings:send-reminders')->assertSuccessful();
        Notification::assertSentToTimes($this->student, BookingReminder::class, 1);

        $booking->update(['status' => 'in_progress', 'checked_in_at' => now()]);
        $this->travelTo($this->day->copy()->setTime(10, 31));
        $this->artisan('bookings:send-reminders')->assertSuccessful();
        Notification::assertSentTo($this->student, LaundryFinished::class);
    }

    public function test_staff_record_a_walk_in_that_starts_now(): void
    {
        $this->travelTo($this->day->copy()->setTime(10, 7));

        Sanctum::actingAs($this->student);
        $this->postJson('/api/walk-ins', ['machine_id' => $this->washer->id, 'student_id' => $this->student->id])->assertForbidden();

        Sanctum::actingAs($this->staff);
        $this->postJson('/api/walk-ins', ['machine_id' => $this->washer->id, 'student_id' => $this->student->id])
            ->assertCreated()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.is_walk_in', true)
            ->assertJsonPath('data.start_time', '10:07:00')
            ->assertJsonPath('data.end_time', '10:37:00');

        $this->assertSame('in_use', $this->washer->fresh()->status);

        // The machine is now busy: a second walk-in is rejected
        $other = User::factory()->student()->create();
        $this->postJson('/api/walk-ins', ['machine_id' => $this->washer->id, 'student_id' => $other->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['machine_id']);
    }

    public function test_waitlisted_student_is_told_when_a_slot_frees_up(): void
    {
        Notification::fake();
        $waiting = User::factory()->student()->create();
        $booking = $this->bookingAt('15:00');

        Sanctum::actingAs($waiting);
        $this->postJson('/api/waitlist', ['machine_type' => 'washer', 'booking_date' => $this->day->toDateString()])->assertCreated();
        $this->postJson('/api/waitlist', ['machine_type' => 'washer', 'booking_date' => $this->day->toDateString()])->assertOk();
        $this->getJson('/api/waitlist')->assertOk()->assertJsonCount(1, 'data');

        Sanctum::actingAs($this->student);
        $this->patchJson("/api/bookings/{$booking->id}/cancel", ['cancellation_reason' => 'Exam'])->assertOk();

        Notification::assertSentTo($waiting, WaitlistSlotAvailable::class);
        $this->assertNotNull(WaitlistEntry::first()->notified_at);
    }

    public function test_putting_a_machine_into_maintenance_cancels_its_upcoming_bookings(): void
    {
        Notification::fake();
        $booking = $this->bookingAt('16:00');
        Machine::factory()->washer()->create(['machine_number' => 'WM-02', 'cycle_minutes' => 30]);

        Sanctum::actingAs($this->staff);
        $this->putJson("/api/machines/{$this->washer->id}", ['status' => 'maintenance'])
            ->assertOk()
            ->assertJsonPath('data.status', 'maintenance')
            ->assertJsonPath('meta.cancelled_bookings', 1);

        $this->assertSame('cancelled_by_system', $booking->fresh()->status);
        Notification::assertSentTo(
            $this->student,
            BookingCancelledBySystem::class,
            fn ($n) => $n->suggestion !== null && $n->suggestion['machine_number'] === 'WM-02',
        );
    }

    public function test_issue_report_notifies_admins_and_can_take_the_machine_out_of_service(): void
    {
        Notification::fake();
        $booking = $this->bookingAt('17:00');

        Sanctum::actingAs($this->student);
        $this->postJson("/api/machines/{$this->washer->id}/issues", ['description' => 'Leaking'])->assertForbidden();

        Sanctum::actingAs($this->staff);
        $issueId = $this->postJson("/api/machines/{$this->washer->id}/issues", [
            'description' => 'Water leaking from the door',
            'severity' => 'high',
            'set_maintenance' => true,
        ])
            ->assertCreated()
            ->assertJsonPath('data.severity', 'high')
            ->assertJsonPath('meta.cancelled_bookings', 1)
            ->json('data.id');

        $this->assertSame('maintenance', $this->washer->fresh()->status);
        $this->assertSame('cancelled_by_system', $booking->fresh()->status);
        Notification::assertSentTo($this->admin, MachineIssueReported::class);

        $this->getJson('/api/machine-issues?status=open')->assertOk()->assertJsonCount(1, 'data');
        $this->patchJson("/api/machine-issues/{$issueId}", ['status' => 'resolved', 'resolution_note' => 'Seal replaced'])
            ->assertOk()
            ->assertJsonPath('data.status', 'resolved');
    }

    public function test_starting_work_on_an_issue_takes_the_machine_down_and_resolving_brings_it_back(): void
    {
        Notification::fake();
        $booking = $this->bookingAt('17:00');

        foreach ([$this->staff, $this->admin] as $worker) {
            $this->washer->update(['status' => 'available']);
            $issueId = MachineIssue::create(['machine_id' => $this->washer->id, 'reported_by' => $this->staff->id, 'description' => 'Drum noise', 'severity' => 'medium', 'status' => 'open'])->id;

            Sanctum::actingAs($worker);
            $this->patchJson("/api/machine-issues/{$issueId}", ['status' => 'in_progress'])
                ->assertOk()
                ->assertJsonPath('data.status', 'in_progress');
            $this->assertSame('maintenance', $this->washer->fresh()->status, ucfirst($worker->role).' starts work');

            $this->patchJson("/api/machine-issues/{$issueId}", ['status' => 'resolved', 'resolution_note' => 'Bearing replaced'])->assertOk();
            $this->assertSame('available', $this->washer->fresh()->status, ucfirst($worker->role).' resolves');
        }

        $this->assertSame('cancelled_by_system', $booking->fresh()->status, 'Upcoming bookings are cancelled when work starts');
        $this->assertSame(0, $this->student->strikes()->count());
    }

    public function test_the_machine_stays_in_maintenance_while_another_issue_is_still_being_fixed(): void
    {
        $issue = fn () => MachineIssue::create(['machine_id' => $this->washer->id, 'reported_by' => $this->staff->id, 'description' => 'Problem', 'severity' => 'low', 'status' => 'open'])->id;
        [$first, $second] = [$issue(), $issue()];

        Sanctum::actingAs($this->staff);
        $this->patchJson("/api/machine-issues/{$first}", ['status' => 'in_progress'])->assertOk();
        $this->patchJson("/api/machine-issues/{$second}", ['status' => 'in_progress'])->assertOk();

        $this->patchJson("/api/machine-issues/{$first}", ['status' => 'resolved'])->assertOk();
        $this->assertSame('maintenance', $this->washer->fresh()->status);

        $this->patchJson("/api/machine-issues/{$second}", ['status' => 'resolved'])->assertOk();
        $this->assertSame('available', $this->washer->fresh()->status);
    }

    public function test_resolving_never_touches_a_machine_that_is_out_of_service(): void
    {
        $this->washer->update(['status' => 'out_of_service']);
        $id = MachineIssue::create(['machine_id' => $this->washer->id, 'reported_by' => $this->staff->id, 'description' => 'Broken', 'severity' => 'high', 'status' => 'open'])->id;

        Sanctum::actingAs($this->staff);
        $this->patchJson("/api/machine-issues/{$id}", ['status' => 'resolved'])->assertOk();

        $this->assertSame('out_of_service', $this->washer->fresh()->status);
    }

    public function test_admin_changes_settings_and_the_rules_follow(): void
    {
        Sanctum::actingAs($this->staff);
        $this->putJson('/api/admin/settings', ['max_active_bookings' => 1])->assertForbidden();

        Sanctum::actingAs($this->admin);
        $this->getJson('/api/admin/settings')->assertOk()->assertJsonPath('data.max_active_bookings', 2)->assertJsonPath('data.no_show_policy_enabled', false);
        $this->putJson('/api/admin/settings', [])->assertStatus(422);
        $this->putJson('/api/admin/settings', ['start_time_step_minutes' => 7])->assertStatus(422)->assertJsonValidationErrors(['start_time_step_minutes']);
        $this->putJson('/api/admin/settings', ['max_active_bookings' => 1, 'start_time_step_minutes' => 30])
            ->assertOk()
            ->assertJsonPath('data.max_active_bookings', 1)
            ->assertJsonPath('data.start_time_step_minutes', 30);

        Sanctum::actingAs($this->student);
        $this->postJson('/api/bookings', ['machine_id' => $this->washer->id, 'booking_date' => $this->day->toDateString(), 'start_time' => '09:15'])
            ->assertStatus(422)->assertJsonValidationErrors(['start_time']); // not a 30-minute step
        $this->postJson('/api/bookings', ['machine_id' => $this->washer->id, 'booking_date' => $this->day->toDateString(), 'start_time' => '09:30'])
            ->assertCreated();
        $this->postJson('/api/bookings', ['machine_id' => $this->washer->id, 'booking_date' => $this->day->toDateString(), 'start_time' => '11:00'])
            ->assertStatus(422)->assertJsonValidationErrors(['student_id']); // limit is now 1
    }

    public function test_live_board_and_staff_today_board(): void
    {
        OperatingHour::create(['day_of_week' => strtolower($this->day->format('l')), 'opening_time' => '08:00:00', 'closing_time' => '22:00:00', 'is_closed' => false]);
        $this->bookingAt('10:00');
        $broken = Machine::factory()->washer()->create(['machine_number' => 'WM-09', 'status' => 'maintenance']);

        $this->travelTo($this->day->copy()->setTime(9, 45));
        Sanctum::actingAs($this->student);

        $rows = collect($this->getJson('/api/machines/availability?type=washer')->assertOk()->json('data'))->keyBy('machine_number');
        $this->assertSame('reserved_soon', $rows['WM-01']['badge']);
        $this->assertSame('maintenance', $rows['WM-09']['badge']);
        $this->assertSame([['start_time' => '10:00', 'end_time' => '10:30', 'status' => 'confirmed']], $rows['WM-01']['booked_slots']);

        $this->getJson('/api/staff/today')->assertForbidden();

        Sanctum::actingAs($this->staff);
        $this->getJson('/api/staff/today')
            ->assertOk()
            ->assertJsonPath('data.0.machine.machine_number', 'WM-01')
            ->assertJsonPath('data.0.bookings.0.student.id', $this->student->id)
            ->assertJsonPath('meta.counts.confirmed', 1);
    }

    public function test_qr_secret_is_shown_to_admins_only_and_can_be_regenerated(): void
    {
        Sanctum::actingAs($this->student);
        $this->getJson("/api/machines/{$this->washer->id}")->assertOk()->assertJsonMissingPath('data.qr_token');
        $this->postJson("/api/machines/{$this->washer->id}/qr-token")->assertForbidden();

        Sanctum::actingAs($this->admin);
        $old = $this->getJson("/api/machines/{$this->washer->id}")->assertOk()->json('data.qr_token');
        $this->assertSame(32, strlen($old));

        $new = $this->postJson("/api/machines/{$this->washer->id}/qr-token")->assertOk()->json('data.qr_token');
        $this->assertNotSame($old, $new);
        $this->assertStringContainsString($new, $this->getJson("/api/machines/{$this->washer->id}")->json('data.check_in_url'));
    }
}
