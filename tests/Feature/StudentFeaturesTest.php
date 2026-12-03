<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Machine;
use App\Models\OperatingHour;
use App\Models\Strike;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Notifications\BookingCancelledBySystem;
use App\Notifications\LaundryFinished;
use App\Notifications\WaitlistSlotAvailable;
use App\Services\CheckInService;
use App\Services\SettingsService;
use App\Services\StrikeService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The student's point of view from sign-up to check-in, plus regression tests
 * for the bugs found in the code analysis (finished notice, quota, waitlist,
 * concurrency locks, deleted accounts, ban/waive).
 */
class StudentFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private User $staff;

    private User $admin;

    private Machine $washer;

    private Carbon $monday;

    protected function setUp(): void
    {
        parent::setUp();

        $this->student = User::factory()->student()->create();
        $this->staff = User::factory()->staff()->create();
        $this->admin = User::factory()->admin()->create();
        $this->washer = Machine::factory()->washer()->create(['machine_number' => 'WM-01', 'cycle_minutes' => 30, 'status' => 'available']);
        $this->monday = now()->next(Carbon::MONDAY)->startOfDay();

        foreach (['monday', 'tuesday', 'wednesday', 'thursday', 'sunday'] as $day) {
            OperatingHour::create(['day_of_week' => $day, 'opening_time' => '08:00:00', 'closing_time' => '22:00:00', 'is_closed' => false]);
        }
        OperatingHour::create(['day_of_week' => 'friday', 'opening_time' => '08:00:00', 'closing_time' => '19:00:00', 'is_closed' => false]);
        OperatingHour::create(['day_of_week' => 'saturday', 'opening_time' => '19:00:00', 'closing_time' => '22:00:00', 'is_closed' => false]);
    }

    private function enablePolicy(): void
    {
        app(SettingsService::class)->update(['no_show_policy_enabled' => true]);
    }

    private function bookingAt(string $start, array $overrides = [], ?User $student = null, ?Machine $machine = null): Booking
    {
        $startAt = $this->monday->copy()->setTimeFromTimeString($start);

        return Booking::factory()->create($overrides + [
            'student_id' => ($student ?? $this->student)->id,
            'machine_id' => ($machine ?? $this->washer)->id,
            'booking_date' => $startAt->toDateString(),
            'start_time' => $startAt->format('H:i:s'),
            'end_time' => $startAt->copy()->addMinutes(30)->format('H:i:s'),
            'status' => 'confirmed',
        ]);
    }

    private function book(string $start, ?Machine $machine = null)
    {
        return $this->postJson('/api/bookings', [
            'machine_id' => ($machine ?? $this->washer)->id,
            'booking_date' => $this->monday->toDateString(),
            'start_time' => $start,
        ]);
    }

    // ───────────────────────── Account and session ─────────────────────────

    public function test_student_registers_signs_in_and_uses_the_token(): void
    {
        $payload = ['name' => 'Mia Student', 'email' => 'Mia@Student.edu', 'password' => 'Secret123', 'role' => 'admin'];

        $this->postJson('/api/register', $payload)
            ->assertCreated()
            ->assertJsonPath('user.role', 'student')
            ->assertJsonPath('user.email', 'mia@student.edu');

        // The same email with other capital letters is the same account
        $this->postJson('/api/register', ['email' => 'MIA@student.EDU'] + $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $token = $this->postJson('/api/login', ['email' => 'MIA@STUDENT.EDU', 'password' => 'Secret123'])
            ->assertOk()
            ->json('token');

        $this->withToken($token)->getJson('/api/user')->assertOk()->assertJsonPath('data.role', 'student');

        $this->withToken($token)->getJson('/api/me/standing')
            ->assertOk()
            ->assertJsonPath('data.level', 'good')
            ->assertJsonPath('data.active_booking_limit', 2)
            ->assertJsonPath('data.is_banned', false);
    }

    public function test_a_guest_cannot_use_student_endpoints(): void
    {
        $this->getJson('/api/bookings')->assertUnauthorized();
        $this->getJson('/api/notifications')->assertUnauthorized();
        $this->postJson('/api/check-in', [])->assertUnauthorized();
    }

    // ───────────────────────── Finding a machine and booking ─────────────────────────

    public function test_student_books_a_slot_and_the_end_time_is_start_plus_cycle(): void
    {
        Sanctum::actingAs($this->student);

        $this->getJson("/api/machines/availability?date={$this->monday->toDateString()}")->assertOk();

        $slots = fn () => array_column(
            $this->getJson("/api/bookings/available-slots?machine_id={$this->washer->id}&date={$this->monday->toDateString()}")
                ->assertOk()->json('data.slots'),
            'start_time',
        );

        $this->assertContains('09:00', $slots());

        $this->book('09:00')
            ->assertCreated()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.start_time', '09:00:00')
            ->assertJsonPath('data.end_time', '09:30:00');

        $after = $slots();
        $this->assertNotContains('09:00', $after);
        $this->assertNotContains('08:45', $after);
        $this->assertContains('09:30', $after);

        $this->getJson('/api/bookings')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_student_cannot_see_or_cancel_another_students_booking(): void
    {
        $other = User::factory()->student()->create();
        $booking = $this->bookingAt('12:00', student: $other);

        Sanctum::actingAs($this->student);
        $this->getJson("/api/bookings/{$booking->id}")->assertForbidden();
        $this->patchJson("/api/bookings/{$booking->id}/cancel")->assertForbidden();
        $this->getJson('/api/bookings')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_a_finished_cycle_frees_the_quota_before_the_status_job_runs(): void
    {
        $this->travelTo($this->monday->copy()->setTime(12, 0));
        Sanctum::actingAs($this->student);

        // 08:00-08:30 is over but still "confirmed" (the 10-minute job has not run); 14:00 is upcoming
        $this->bookingAt('08:00');
        $this->bookingAt('14:00');

        $this->book('16:00')->assertCreated();
        $this->book('17:00')->assertStatus(422)->assertJsonValidationErrors(['student_id']);
    }

    public function test_cancel_cut_off_is_exactly_the_setting(): void
    {
        $this->travelTo($this->monday->copy()->setTime(10, 0));
        Sanctum::actingAs($this->student);

        $tooLate = $this->bookingAt('10:29');
        $ok = $this->bookingAt('10:30');

        $this->patchJson("/api/bookings/{$tooLate->id}/cancel")->assertStatus(422)->assertJsonValidationErrors(['status']);
        $this->patchJson("/api/bookings/{$ok->id}/cancel", ['cancellation_reason' => 'Exam'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');
    }

    public function test_creating_a_booking_locks_the_student_and_the_machine(): void
    {
        Sanctum::actingAs($this->student);
        DB::enableQueryLog();

        $this->book('09:00')->assertCreated();

        $locks = collect(DB::getQueryLog())
            ->pluck('query')
            ->filter(fn ($sql) => str_contains(strtolower($sql), 'for update'))
            ->map('strtolower');

        $this->assertTrue($locks->contains(fn ($sql) => str_contains($sql, '"users"')), 'The student row is locked (quota and ban)');
        $this->assertTrue($locks->contains(fn ($sql) => str_contains($sql, '"machines"')), 'The machine row is locked (overlap)');
    }

    public function test_a_banned_student_cannot_book(): void
    {
        $this->student->update(['banned_until' => now()->addDays(3), 'ban_reason' => 'test']);
        Sanctum::actingAs($this->student);

        $this->book('09:00')->assertStatus(422)->assertJsonValidationErrors(['student_id']);
    }

    // ───────────────────────── Waitlist ─────────────────────────

    public function test_waitlist_rules(): void
    {
        $date = $this->monday->toDateString();

        Sanctum::actingAs($this->staff);
        $this->postJson('/api/waitlist', ['machine_type' => 'washer', 'booking_date' => $date])->assertForbidden();

        Sanctum::actingAs($this->student);
        $this->postJson('/api/waitlist', ['machine_type' => 'washer', 'booking_date' => now()->subDay()->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors(['booking_date']);
        $this->postJson('/api/waitlist', ['machine_type' => 'toaster', 'booking_date' => $date])
            ->assertStatus(422)->assertJsonValidationErrors(['machine_type']);

        $id = $this->postJson('/api/waitlist', ['machine_type' => 'washer', 'booking_date' => $date])->assertCreated()->json('data.id');
        $this->postJson('/api/waitlist', ['machine_type' => 'washer', 'booking_date' => $date])->assertOk();
        $this->assertSame(1, WaitlistEntry::count());

        Sanctum::actingAs(User::factory()->student()->create());
        $this->deleteJson("/api/waitlist/{$id}")->assertForbidden();

        Sanctum::actingAs($this->student);
        $this->deleteJson("/api/waitlist/{$id}")->assertNoContent();
    }

    public function test_only_the_oldest_waiter_is_told_and_the_next_one_gets_the_next_slot(): void
    {
        $this->travelTo($this->monday->copy()->subDay()->setTime(9, 0));
        $first = User::factory()->student()->create();
        $second = User::factory()->student()->create();
        $date = $this->monday->toDateString();

        WaitlistEntry::factory()->create(['user_id' => $first->id, 'machine_type' => 'washer', 'booking_date' => $date, 'notified_at' => null, 'created_at' => now()->subHour()]);
        WaitlistEntry::factory()->create(['user_id' => $second->id, 'machine_type' => 'washer', 'booking_date' => $date, 'notified_at' => null, 'created_at' => now()]);

        $a = $this->bookingAt('15:00');
        $b = $this->bookingAt('16:00');

        Notification::fake();
        Sanctum::actingAs($this->student);

        $this->patchJson("/api/bookings/{$a->id}/cancel")->assertOk();
        Notification::assertSentTo($first, WaitlistSlotAvailable::class);
        Notification::assertNotSentTo($second, WaitlistSlotAvailable::class);
        Notification::assertNotSentTo($this->student, WaitlistSlotAvailable::class);

        $this->patchJson("/api/bookings/{$b->id}/cancel")->assertOk();
        Notification::assertSentTo($second, WaitlistSlotAvailable::class);
        Notification::assertSentToTimes($first, WaitlistSlotAvailable::class, 1);
    }

    public function test_a_waiter_whose_account_was_removed_is_skipped(): void
    {
        $this->travelTo($this->monday->copy()->subDay()->setTime(9, 0));
        $gone = User::factory()->student()->create();
        $waiting = User::factory()->student()->create();
        $date = $this->monday->toDateString();

        WaitlistEntry::factory()->create(['user_id' => $gone->id, 'machine_type' => 'washer', 'booking_date' => $date, 'notified_at' => null, 'created_at' => now()->subHour()]);
        WaitlistEntry::factory()->create(['user_id' => $waiting->id, 'machine_type' => 'washer', 'booking_date' => $date, 'notified_at' => null, 'created_at' => now()]);
        $gone->delete();

        $booking = $this->bookingAt('15:00');
        Notification::fake();
        Sanctum::actingAs($this->student);

        $this->patchJson("/api/bookings/{$booking->id}/cancel")->assertOk();

        Notification::assertSentTo($waiting, WaitlistSlotAvailable::class);
    }

    public function test_a_slot_that_already_started_is_not_offered_to_the_waitlist(): void
    {
        $this->enablePolicy();
        $waiting = User::factory()->student()->create();
        WaitlistEntry::factory()->create(['user_id' => $waiting->id, 'machine_type' => 'washer', 'booking_date' => $this->monday->toDateString(), 'notified_at' => null]);

        $booking = $this->bookingAt('10:00');
        Notification::fake();

        $this->travelTo($this->monday->copy()->setTime(10, 15));
        $this->artisan('bookings:detect-no-shows')->assertSuccessful();

        $this->assertSame('no_show', $booking->fresh()->status);
        Notification::assertNotSentTo($waiting, WaitlistSlotAvailable::class);
    }

    public function test_a_machine_breakdown_cancels_without_waking_the_waitlist_but_tells_the_student(): void
    {
        $waiting = User::factory()->student()->create();
        WaitlistEntry::factory()->create(['user_id' => $waiting->id, 'machine_type' => 'washer', 'booking_date' => $this->monday->toDateString(), 'notified_at' => null]);
        Machine::factory()->washer()->create(['machine_number' => 'WM-02', 'cycle_minutes' => 30, 'status' => 'available']);
        $booking = $this->bookingAt('15:00');

        Notification::fake();
        Sanctum::actingAs($this->staff);
        $this->putJson("/api/machines/{$this->washer->id}", ['status' => 'maintenance'])->assertOk();

        $this->assertSame('cancelled_by_system', $booking->fresh()->status);
        Notification::assertSentTo($this->student, BookingCancelledBySystem::class);
        Notification::assertNotSentTo($waiting, WaitlistSlotAvailable::class);
        $this->assertCount(0, Strike::all(), 'A system cancel is never a strike');
    }

    // ───────────────────────── Notifications (the bell) ─────────────────────────

    public function test_notification_centre_shows_new_events_at_the_next_poll(): void
    {
        Sanctum::actingAs($this->student);

        $this->getJson('/api/notifications')->assertOk()->assertJsonPath('meta.unread_count', 0);

        $this->book('09:00')->assertCreated();

        $list = $this->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('meta.unread_count', 1)
            ->assertJsonPath('data.0.type', 'booking_confirmed')
            ->assertJsonPath('data.0.is_read', false);
        $id = $list->json('data.0.id');

        $this->getJson('/api/notifications?unread=1')->assertOk()->assertJsonCount(1, 'data');

        $this->patchJson("/api/notifications/{$id}/read")->assertOk()->assertJsonPath('data.is_read', true);
        $this->getJson('/api/notifications?unread=1')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.unread_count', 0);

        $this->book('10:00')->assertCreated();
        $this->getJson('/api/notifications')->assertJsonPath('meta.unread_count', 1);
        $this->postJson('/api/notifications/read-all')->assertOk()->assertJsonPath('updated', 1);
        $this->getJson('/api/notifications')->assertJsonPath('meta.unread_count', 0);
    }

    public function test_notification_ids_are_validated_and_private(): void
    {
        $other = User::factory()->student()->create();
        Sanctum::actingAs($other);
        $this->book('09:00')->assertCreated();
        $theirs = $this->getJson('/api/notifications')->json('data.0.id');

        Sanctum::actingAs($this->student);
        $this->patchJson('/api/notifications/not-a-uuid/read')->assertNotFound();
        $this->patchJson('/api/notifications/12345/read')->assertNotFound();
        $this->patchJson('/api/notifications/'.fake()->uuid().'/read')->assertNotFound();
        $this->patchJson("/api/notifications/{$theirs}/read")->assertNotFound();
        $this->getJson('/api/notifications')->assertJsonPath('meta.unread_count', 0);
    }

    public function test_laundry_finished_notice_is_sent_even_when_the_status_job_runs_first(): void
    {
        $booking = $this->bookingAt('10:00', ['status' => 'in_progress', 'checked_in_at' => $this->monday->copy()->setTime(10, 0)]);
        Notification::fake();

        // 10:30:00 is a multiple of ten minutes: both scheduled jobs fire in the same minute
        $this->travelTo($this->monday->copy()->setTime(10, 30));
        $this->artisan('laundry:update-statuses')->assertSuccessful();
        $this->assertSame('completed', $booking->fresh()->status);

        $this->artisan('bookings:send-reminders')->assertSuccessful();
        $this->artisan('bookings:send-reminders')->assertSuccessful();

        Notification::assertSentToTimes($this->student, LaundryFinished::class, 1);
    }

    public function test_laundry_finished_notice_is_not_sent_for_old_bookings_after_an_outage(): void
    {
        $this->bookingAt('10:00', ['status' => 'completed', 'checked_in_at' => $this->monday->copy()->setTime(10, 0)]);
        Notification::fake();

        $this->travelTo($this->monday->copy()->setTime(20, 0));
        $this->artisan('bookings:send-reminders')->assertSuccessful();

        Notification::assertNotSentTo($this->student, LaundryFinished::class);
    }

    // ───────────────────────── No-shows, strikes and bans ─────────────────────────

    public function test_no_show_job_skips_a_removed_student_and_keeps_going(): void
    {
        $this->enablePolicy();
        $gone = User::factory()->student()->create();
        $later = User::factory()->student()->create();
        $machine2 = Machine::factory()->washer()->create(['machine_number' => 'WM-02', 'cycle_minutes' => 30, 'status' => 'available']);

        $orphan = $this->bookingAt('09:00', student: $gone);
        $missed = $this->bookingAt('09:00', student: $later, machine: $machine2);
        $gone->delete();

        $this->travelTo($this->monday->copy()->setTime(9, 30));
        $this->artisan('bookings:detect-no-shows')->assertSuccessful();

        $this->assertSame('cancelled_by_system', $orphan->fresh()->status);
        $this->assertSame('no_show', $missed->fresh()->status);
        $this->assertSame(1, $later->strikes()->count());
    }

    public function test_bookings_missed_long_ago_are_recorded_but_earn_no_strike(): void
    {
        $this->enablePolicy();
        $booking = $this->bookingAt('09:00');

        // The scheduler was down for three days
        $this->travelTo($this->monday->copy()->addDays(3)->setTime(9, 0));
        $this->artisan('bookings:detect-no-shows')->assertSuccessful();

        $this->assertSame('no_show', $booking->fresh()->status);
        $this->assertSame(0, $this->student->strikes()->count());
        $this->assertFalse($this->student->fresh()->isBanned());
    }

    public function test_a_booking_that_changed_meanwhile_is_not_struck(): void
    {
        $this->enablePolicy();
        $booking = $this->bookingAt('10:00');
        $stale = Booking::find($booking->id);

        // The student checked in after the stale copy was loaded
        Booking::whereKey($booking->id)->update(['status' => 'in_progress', 'checked_in_at' => now()]);

        $this->travelTo($this->monday->copy()->setTime(10, 15));
        Sanctum::actingAs($this->staff);

        $this->expectException(ValidationException::class);

        try {
            app(CheckInService::class)->markNoShow($stale, $this->staff);
        } finally {
            $this->assertSame('in_progress', $booking->fresh()->status);
            $this->assertSame(0, Strike::count());
        }
    }

    public function test_manual_no_show_needs_the_policy_and_a_closed_window(): void
    {
        $booking = $this->bookingAt('10:00');
        $this->travelTo($this->monday->copy()->setTime(10, 30));
        Sanctum::actingAs($this->staff);

        $this->patchJson("/api/bookings/{$booking->id}/no-show")->assertStatus(422)->assertJsonValidationErrors(['status']);
        $this->assertSame(0, Strike::count());
    }

    public function test_waiving_an_old_strike_does_not_lift_a_newer_ban(): void
    {
        $oldBan = now()->subDays(10)->startOfSecond();
        $newBan = now()->subHour()->startOfSecond();

        $old = Strike::factory()->count(3)->create(['user_id' => $this->student->id, 'reset_at' => $oldBan, 'expires_at' => now()->addDays(20)]);
        $new = Strike::factory()->count(3)->create(['user_id' => $this->student->id, 'reset_at' => $newBan, 'expires_at' => now()->addDays(29)]);
        $this->student->update(['banned_until' => now()->addDays(6), 'ban_reason' => '3 missed bookings']);

        Sanctum::actingAs($this->staff);

        // A strike from the finished ban: nothing else changes
        $this->patchJson("/api/strikes/{$old[2]->id}/waive", ['reason' => 'Late appeal'])->assertOk();
        $this->assertTrue($this->student->fresh()->isBanned(), 'The current ban stays');
        $this->assertSame(6, Strike::whereNotNull('reset_at')->count(), 'Every strike stays used for its ban, none is revived');
        $this->assertSame(0, $this->student->strikes()->counting()->count());

        // A strike from the current ban: the ban is lifted and only that ban's strikes count again
        $this->patchJson("/api/strikes/{$new[2]->id}/waive", ['reason' => 'He came'])->assertOk();
        $student = $this->student->fresh();
        $this->assertFalse($student->isBanned());
        $this->assertSame(2, $student->strikes()->counting()->count());
        $this->assertSame(3, Strike::where('reset_at', $oldBan)->count(), 'The older ban keeps its strikes used');
    }

    public function test_a_shorter_automatic_ban_never_shortens_a_longer_one(): void
    {
        $this->student->update(['banned_until' => now()->addDays(20), 'ban_reason' => 'Admin decision']);
        $until = $this->student->banned_until->copy();

        app(StrikeService::class)->ban($this->student, 7, '3 missed bookings');

        $this->assertTrue($this->student->fresh()->banned_until->gte($until->subSecond()));
    }

    public function test_student_appeals_a_strike_once_and_only_their_own(): void
    {
        $strike = Strike::factory()->create(['user_id' => $this->student->id]);
        $message = ['message' => 'I was at the dentist, here is the note.'];

        Sanctum::actingAs(User::factory()->student()->create());
        $this->postJson("/api/strikes/{$strike->id}/appeal", $message)->assertForbidden();

        Sanctum::actingAs($this->student);
        $this->postJson("/api/strikes/{$strike->id}/appeal", ['message' => 'short'])->assertStatus(422);
        $this->postJson("/api/strikes/{$strike->id}/appeal", $message)->assertCreated();
        $this->postJson("/api/strikes/{$strike->id}/appeal", $message)->assertStatus(422);
    }

    public function test_appeals_close_after_48_hours(): void
    {
        $strike = Strike::factory()->create(['user_id' => $this->student->id, 'created_at' => now()->subHours(48)->subMinute()]);
        $fresh = Strike::factory()->create(['user_id' => $this->student->id, 'created_at' => now()->subHours(47)->subMinutes(59)]);
        Sanctum::actingAs($this->student);

        $this->postJson("/api/strikes/{$strike->id}/appeal", ['message' => 'Please look at this again.'])->assertStatus(422);
        $this->postJson("/api/strikes/{$fresh->id}/appeal", ['message' => 'Please look at this again.'])->assertCreated();
    }

    // ───────────────────────── Staff corrections must follow the rules ─────────────────────────

    public function test_staff_cancelling_through_update_tells_the_waitlist(): void
    {
        $waiting = User::factory()->student()->create();
        WaitlistEntry::factory()->create(['user_id' => $waiting->id, 'machine_type' => 'washer', 'booking_date' => $this->monday->toDateString(), 'notified_at' => null]);
        $booking = $this->bookingAt('15:00');

        Notification::fake();
        Sanctum::actingAs($this->staff);
        $this->patchJson("/api/bookings/{$booking->id}", ['status' => 'cancelled'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        Notification::assertSentTo($waiting, WaitlistSlotAvailable::class);
    }

    public function test_staff_cannot_reactivate_a_booking_around_the_rules(): void
    {
        $cancelled = $this->bookingAt('15:00', ['status' => 'cancelled']);
        Sanctum::actingAs($this->staff);

        // Someone else took the slot meanwhile
        $this->bookingAt('15:00', student: User::factory()->student()->create());
        $this->patchJson("/api/bookings/{$cancelled->id}", ['status' => 'confirmed'])->assertStatus(422)->assertJsonValidationErrors(['status']);

        // A banned student cannot get a booking back either
        $other = $this->bookingAt('18:00', ['status' => 'cancelled']);
        $this->student->update(['banned_until' => now()->addDays(2), 'ban_reason' => 'test']);
        $this->patchJson("/api/bookings/{$other->id}", ['status' => 'confirmed'])->assertStatus(422)->assertJsonValidationErrors(['student_id']);

        // Once the ban is over and the slot is free it works
        $this->student->update(['banned_until' => null, 'ban_reason' => null]);
        $this->patchJson("/api/bookings/{$other->id}", ['status' => 'confirmed'])->assertOk()->assertJsonPath('data.status', 'confirmed');
    }

    // ───────────────────────── Closing an account ─────────────────────────

    public function test_removing_a_student_frees_their_slots_and_waitlist(): void
    {
        $booking = $this->bookingAt('15:00');
        WaitlistEntry::factory()->create(['user_id' => $this->student->id, 'machine_type' => 'dryer', 'booking_date' => $this->monday->toDateString()]);

        Sanctum::actingAs($this->admin);
        $this->deleteJson("/api/admin/students/{$this->student->id}")->assertNoContent();

        $this->assertSame('cancelled_by_system', $booking->fresh()->status);
        $this->assertSame(0, WaitlistEntry::where('user_id', $this->student->id)->count());
        $this->assertSame(0, Strike::count());
    }

    public function test_deactivating_a_student_frees_their_slots(): void
    {
        $booking = $this->bookingAt('15:00');

        Sanctum::actingAs($this->admin);
        $this->patchJson("/api/admin/students/{$this->student->id}/deactivate")->assertOk();

        $this->assertSame('cancelled_by_system', $booking->fresh()->status);
    }
}
