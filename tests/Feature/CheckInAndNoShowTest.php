<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Machine;
use App\Models\MachineIssue;
use App\Models\Strike;
use App\Models\User;
use App\Notifications\AppealSubmitted;
use App\Notifications\BookingBanIssued;
use App\Notifications\StrikeIssued;
use App\Services\SettingsService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Phase 3: QR check-in with staff fallback, no-show detection, the strike
 * ladder (warning → final warning → 7-day ban), waivers and appeals.
 */
class CheckInAndNoShowTest extends TestCase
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
        $this->washer = Machine::factory()->washer()->create(['machine_number' => 'WM-03', 'cycle_minutes' => 30, 'status' => 'available']);
        $this->day = now()->next(Carbon::TUESDAY)->startOfDay();
    }

    private function bookingAt(string $start, ?Machine $machine = null, ?Carbon $day = null): Booking
    {
        $startAt = ($day ?? $this->day)->copy()->setTimeFromTimeString($start);

        return Booking::factory()->create([
            'student_id' => $this->student->id,
            'machine_id' => ($machine ?? $this->washer)->id,
            'booking_date' => $startAt->toDateString(),
            'start_time' => $startAt->format('H:i:s'),
            'end_time' => $startAt->copy()->addMinutes(30)->format('H:i:s'),
            'status' => 'confirmed',
        ]);
    }

    private function enablePolicy(): void
    {
        app(SettingsService::class)->update(['no_show_policy_enabled' => true]);
    }

    private function scan(?string $token = null, ?string $machineNumber = null)
    {
        return $this->postJson('/api/check-in', [
            'machine_number' => $machineNumber ?? $this->washer->machine_number,
            'token' => $token ?? $this->washer->qr_token,
        ]);
    }

    public function test_qr_check_in_inside_the_window_starts_the_booking(): void
    {
        $booking = $this->bookingAt('10:00');
        $this->travelTo($this->day->copy()->setTime(9, 55));
        Sanctum::actingAs($this->student);

        $this->scan()
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.check_in_method', 'qr');

        $this->assertSame('in_use', $this->washer->fresh()->status);
        $this->assertNotNull($booking->fresh()->checked_in_at);
    }

    public function test_qr_check_in_errors_name_the_problem(): void
    {
        $this->bookingAt('10:00');
        $other = Machine::factory()->washer()->create(['machine_number' => 'WM-02']);
        Sanctum::actingAs($this->student);

        $this->travelTo($this->day->copy()->setTime(9, 55));
        $this->scan('not-the-token')->assertStatus(422)->assertJsonValidationErrors(['token']);
        $this->scan($other->qr_token, 'WM-02')
            ->assertStatus(422)
            ->assertJsonFragment(['This booking is for WM-03.']);

        $this->travelTo($this->day->copy()->setTime(9, 30));
        $this->scan()->assertStatus(422)->assertJsonFragment(['Check-in opens at 09:50.']);

        $this->travelTo($this->day->copy()->setTime(10, 20));
        $this->scan()->assertStatus(422)->assertJsonFragment(['The check-in window closed at 10:10. Ask the staff for help.']);
    }

    public function test_staff_can_mark_arrived_and_undo_a_check_in(): void
    {
        $booking = $this->bookingAt('10:00');
        Sanctum::actingAs($this->staff);

        $this->travelTo($this->day->copy()->setTime(9, 0));
        $this->postJson("/api/bookings/{$booking->id}/mark-arrived")->assertStatus(422);

        $this->travelTo($this->day->copy()->setTime(10, 15)); // after the QR window, still during the booking
        $this->postJson("/api/bookings/{$booking->id}/mark-arrived")
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.check_in_method', 'staff');
        $this->assertSame($this->staff->id, $booking->fresh()->checked_in_by);

        $this->postJson("/api/bookings/{$booking->id}/undo-check-in")->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->assertSame('available', $this->washer->fresh()->status);

        Sanctum::actingAs($this->student);
        $this->postJson("/api/bookings/{$booking->id}/mark-arrived")->assertForbidden();
    }

    public function test_strike_ladder_warning_final_warning_then_ban(): void
    {
        Notification::fake();
        $this->enablePolicy();

        // 1st missed booking → warning
        $this->bookingAt('10:00');
        $this->travelTo($this->day->copy()->setTime(10, 11));
        $this->artisan('bookings:detect-no-shows')->assertSuccessful();
        Notification::assertSentTo($this->student, StrikeIssued::class, fn ($n) => $n->title() === 'Warning 1/3');

        // 2nd → final warning, limit drops to 1 active booking
        $this->bookingAt('11:00');
        $this->travelTo($this->day->copy()->setTime(11, 11));
        $this->artisan('bookings:detect-no-shows')->assertSuccessful();
        Notification::assertSentTo($this->student, StrikeIssued::class, fn ($n) => $n->title() === 'Final warning 2/3');

        Sanctum::actingAs($this->student);
        $this->getJson('/api/me/standing')
            ->assertOk()
            ->assertJsonPath('data.level', 'final_warning')
            ->assertJsonPath('data.active_booking_limit', 1);

        $future = $this->bookingAt('09:00', null, $this->day->copy()->addDays(2));
        $this->postJson('/api/bookings', [
            'machine_id' => $this->washer->id,
            'booking_date' => $this->day->copy()->addDays(3)->toDateString(),
            'start_time' => '09:00',
        ])->assertStatus(422)->assertJsonFragment(['While you are on a final warning you may hold only 1 active booking.']);

        // 3rd → 7-day ban; future bookings cancelled by the system; strikes reset
        $this->bookingAt('12:00');
        $this->travelTo($this->day->copy()->setTime(12, 11));
        $this->artisan('bookings:detect-no-shows')->assertSuccessful();

        Notification::assertSentTo($this->student, BookingBanIssued::class);
        $this->student->refresh();
        $this->assertTrue($this->student->isBanned());
        $this->assertTrue($this->student->banned_until->between(now()->addDays(7)->subMinute(), now()->addDays(7)->addMinute()));
        $this->assertSame('cancelled_by_system', $future->fresh()->status);
        $this->assertSame(3, Booking::where('status', 'no_show')->count());

        $this->getJson('/api/me/standing')
            ->assertJsonPath('data.level', 'banned')
            ->assertJsonPath('data.counting_strikes', 0);

        $this->postJson('/api/bookings', [
            'machine_id' => $this->washer->id,
            'booking_date' => $this->day->copy()->addDay()->toDateString(),
            'start_time' => '09:00',
        ])->assertStatus(422)->assertJsonValidationErrors(['student_id']);
    }

    public function test_strikes_older_than_30_days_do_not_count(): void
    {
        Strike::factory()->expired()->count(2)->create(['user_id' => $this->student->id]);
        Strike::factory()->create(['user_id' => $this->student->id]);

        Sanctum::actingAs($this->student);
        $this->getJson('/api/me/standing')
            ->assertOk()
            ->assertJsonPath('data.counting_strikes', 1)
            ->assertJsonPath('data.level', 'warning')
            ->assertJsonPath('data.strike_window_days', 30);
    }

    public function test_policy_switched_off_keeps_the_old_auto_complete_behaviour(): void
    {
        $booking = $this->bookingAt('10:00');
        $this->travelTo($this->day->copy()->setTime(11, 0));

        $this->artisan('bookings:detect-no-shows')->assertSuccessful();
        $this->assertSame('confirmed', $booking->fresh()->status);

        $this->artisan('laundry:update-statuses')->assertSuccessful();
        $this->assertSame('completed', $booking->fresh()->status);
        $this->assertSame(0, Strike::count());
    }

    public function test_policy_on_never_completes_a_booking_nobody_checked_in_to(): void
    {
        $this->enablePolicy();
        $booking = $this->bookingAt('10:00');
        $this->travelTo($this->day->copy()->setTime(11, 0));

        $this->artisan('laundry:update-statuses')->assertSuccessful();
        $this->assertSame('confirmed', $booking->fresh()->status);

        $this->artisan('bookings:detect-no-shows')->assertSuccessful();
        $this->assertSame('no_show', $booking->fresh()->status);
    }

    public function test_a_machine_reported_broken_excuses_the_no_show(): void
    {
        Notification::fake();
        $this->enablePolicy();
        $booking = $this->bookingAt('10:00');

        $this->travelTo($this->day->copy()->setTime(10, 2));
        MachineIssue::factory()->create(['machine_id' => $this->washer->id, 'reported_by' => $this->staff->id]);

        $this->travelTo($this->day->copy()->setTime(10, 15));
        $this->artisan('bookings:detect-no-shows')->assertSuccessful();

        $this->assertSame('cancelled_by_system', $booking->fresh()->status);
        $this->assertSame(0, Strike::count());
    }

    public function test_staff_can_mark_and_undo_a_no_show_which_lifts_the_ban(): void
    {
        Notification::fake();
        $this->enablePolicy();
        Strike::factory()->count(2)->create(['user_id' => $this->student->id]);
        $booking = $this->bookingAt('10:00');
        $this->travelTo($this->day->copy()->setTime(10, 5));

        Sanctum::actingAs($this->staff);

        // The check-in window is still open until 10:10, so the student could still arrive
        $this->patchJson("/api/bookings/{$booking->id}/no-show")->assertStatus(422)->assertJsonValidationErrors(['status']);

        $this->travelTo($this->day->copy()->setTime(10, 11));
        $this->patchJson("/api/bookings/{$booking->id}/no-show")->assertOk()->assertJsonPath('data.status', 'no_show');
        $this->assertTrue($this->student->fresh()->isBanned(), 'Third strike bans');

        $this->patchJson("/api/bookings/{$booking->id}/undo-no-show")->assertOk()->assertJsonPath('data.status', 'in_progress');

        $student = $this->student->fresh();
        $this->assertFalse($student->isBanned(), 'Undoing the no-show lifts the ban');
        $this->assertSame(2, $student->strikes()->counting()->count(), 'The other two strikes count again');
    }

    public function test_staff_waive_a_strike_with_a_reason(): void
    {
        $strike = Strike::factory()->create(['user_id' => $this->student->id]);

        Sanctum::actingAs($this->student);
        $this->patchJson("/api/strikes/{$strike->id}/waive", ['reason' => 'mine'])->assertForbidden();

        Sanctum::actingAs($this->staff);
        $this->patchJson("/api/strikes/{$strike->id}/waive", [])->assertStatus(422)->assertJsonValidationErrors(['reason']);
        $this->patchJson("/api/strikes/{$strike->id}/waive", ['reason' => 'Medical certificate'])
            ->assertOk()
            ->assertJsonPath('data.state', 'waived')
            ->assertJsonPath('data.waive_reason', 'Medical certificate');
    }

    public function test_appeal_once_within_48_hours_and_admin_approves(): void
    {
        Notification::fake();
        $strike = Strike::factory()->create(['user_id' => $this->student->id]);
        $old = Strike::factory()->create(['user_id' => $this->student->id, 'created_at' => now()->subDays(3)]);

        Sanctum::actingAs($this->student);
        $this->postJson("/api/strikes/{$old->id}/appeal", ['message' => 'I was there, honestly.'])->assertStatus(422);

        $appealId = $this->postJson("/api/strikes/{$strike->id}/appeal", ['message' => 'My phone died so I could not scan.'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->json('data.id');
        Notification::assertSentTo($this->admin, AppealSubmitted::class);

        $this->postJson("/api/strikes/{$strike->id}/appeal", ['message' => 'Second try at appealing.'])->assertStatus(422);

        $someoneElse = Strike::factory()->create();
        $this->postJson("/api/strikes/{$someoneElse->id}/appeal", ['message' => 'Not my strike at all.'])->assertForbidden();

        Sanctum::actingAs($this->staff);
        $this->patchJson("/api/appeals/{$appealId}", ['status' => 'approved'])->assertForbidden();

        Sanctum::actingAs($this->admin);
        $this->getJson('/api/appeals?status=pending')->assertOk()->assertJsonCount(1, 'data');
        $this->patchJson("/api/appeals/{$appealId}", ['status' => 'approved', 'review_note' => 'Confirmed by staff'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->assertNotNull($strike->fresh()->waived_at);
        $this->patchJson("/api/appeals/{$appealId}", ['status' => 'rejected'])->assertStatus(422);
    }
}
