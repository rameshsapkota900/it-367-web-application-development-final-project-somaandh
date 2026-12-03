<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\OperatingHour;
use App\Models\User;
use App\Notifications\ShiftAutoClosed;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Staff (only staff, not admins) can clock in only while the laundry is open (08:00-22:00,
 * Friday until 19:00, Saturday from 19:00) and an open shift is closed
 * automatically at closing time.
 */
class AttendanceHoursTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staff;

    private Carbon $monday;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->staff = User::factory()->staff()->create();
        $this->monday = now()->next(Carbon::MONDAY)->startOfDay();
    }

    private function seedHours(): void
    {
        foreach (['monday', 'tuesday', 'wednesday', 'thursday', 'sunday'] as $day) {
            OperatingHour::create(['day_of_week' => $day, 'opening_time' => '08:00:00', 'closing_time' => '22:00:00', 'is_closed' => false]);
        }
        OperatingHour::create(['day_of_week' => 'friday', 'opening_time' => '08:00:00', 'closing_time' => '19:00:00', 'is_closed' => false]);
        OperatingHour::create(['day_of_week' => 'saturday', 'opening_time' => '19:00:00', 'closing_time' => '22:00:00', 'is_closed' => false]);
    }

    private function at(string $time, ?Carbon $day = null): void
    {
        $this->travelTo(($day ?? $this->monday)->copy()->setTimeFromTimeString($time));
    }

    private function openShift(User $user, string $clockIn, ?Carbon $day = null): AttendanceRecord
    {
        return AttendanceRecord::create([
            'staff_id' => $user->id,
            'clock_in' => ($day ?? $this->monday)->copy()->setTimeFromTimeString($clockIn),
            'clock_out' => null,
            'duration_seconds' => null,
        ]);
    }

    // ───────────────────────── Clock-in only while open ─────────────────────────

    public function test_staff_can_clock_in_during_opening_hours(): void
    {
        $this->seedHours();
        $this->at('08:00');
        Sanctum::actingAs($this->staff);

        $this->postJson('/api/attendance/clock-in')
            ->assertCreated()
            ->assertJsonPath('data.staff_id', $this->staff->id)
            ->assertJsonPath('data.is_open', true)
            ->assertJsonPath('data.auto_clocked_out', false);
    }

    public function test_an_admin_cannot_clock_in_or_out_and_has_no_shift(): void
    {
        $this->seedHours();
        $this->at('10:00');
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/attendance/clock-in')
            ->assertForbidden()
            ->assertJsonPath('message', 'Attendance is for staff only: administrators do not clock in.');
        $this->postJson('/api/attendance/clock-out')->assertForbidden();
        $this->getJson('/api/attendance/current')->assertForbidden();

        $this->assertSame(0, AttendanceRecord::count());
    }

    public function test_clock_in_is_refused_before_opening_and_from_closing_time(): void
    {
        $this->seedHours();
        Sanctum::actingAs($this->staff);

        $this->at('07:59');
        $this->postJson('/api/attendance/clock-in')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['attendance'])
            ->assertJsonPath('errors.attendance.0', 'You can clock in from 08:00, when the laundry opens.');

        $this->at('22:00');
        $this->postJson('/api/attendance/clock-in')
            ->assertStatus(422)
            ->assertJsonPath('errors.attendance.0', 'The laundry closed at 22:00, so you can no longer clock in today.');

        $this->at('23:30');
        $this->postJson('/api/attendance/clock-in')->assertStatus(422);

        $this->assertSame(0, AttendanceRecord::count());

        $this->at('21:59');
        $this->postJson('/api/attendance/clock-in')->assertCreated();
    }

    public function test_the_same_limits_apply_to_staff(): void
    {
        $this->seedHours();
        Sanctum::actingAs($this->staff);

        $this->at('06:00');
        $this->postJson('/api/attendance/clock-in')->assertStatus(422);

        $this->at('22:30');
        $this->postJson('/api/attendance/clock-in')->assertStatus(422);
    }

    public function test_friday_closes_at_19_and_saturday_opens_at_19_for_the_sabbath(): void
    {
        $this->seedHours();
        $friday = now()->next(Carbon::FRIDAY)->startOfDay();
        $saturday = now()->next(Carbon::SATURDAY)->startOfDay();
        Sanctum::actingAs($this->staff);

        $this->at('18:59', $friday);
        $this->postJson('/api/attendance/clock-in')->assertCreated();
        AttendanceRecord::query()->delete();

        $this->at('19:00', $friday);
        $this->postJson('/api/attendance/clock-in')->assertStatus(422);

        $this->at('12:00', $saturday);
        $this->postJson('/api/attendance/clock-in')
            ->assertStatus(422)
            ->assertJsonPath('errors.attendance.0', 'You can clock in from 19:00, when the laundry opens.');

        $this->at('19:00', $saturday);
        $this->postJson('/api/attendance/clock-in')->assertCreated();
    }

    public function test_a_closed_day_does_not_allow_clock_in(): void
    {
        $this->seedHours();
        OperatingHour::whereRaw('lower(day_of_week) = ?', ['monday'])->update(['is_closed' => true]);
        Sanctum::actingAs($this->staff);

        $this->at('10:00');
        $this->postJson('/api/attendance/clock-in')
            ->assertStatus(422)
            ->assertJsonPath('errors.attendance.0', 'The laundry is closed today, so you cannot clock in.');
    }

    public function test_admin_changing_the_hours_changes_the_clock_in_window(): void
    {
        $this->seedHours();
        $hour = OperatingHour::whereRaw('lower(day_of_week) = ?', ['monday'])->first();

        $this->at('09:00');
        Sanctum::actingAs($this->admin);
        $this->putJson("/api/operating-hours/{$hour->id}", ['opening_time' => '08:00', 'closing_time' => '20:00', 'is_closed' => false])->assertOk();

        Sanctum::actingAs($this->staff);
        $this->at('20:30');
        $this->postJson('/api/attendance/clock-in')->assertStatus(422);

        $this->at('19:30');
        $this->postJson('/api/attendance/clock-in')->assertCreated();
    }

    public function test_without_configured_hours_nothing_is_restricted(): void
    {
        Sanctum::actingAs($this->staff);

        $this->at('03:00');
        $this->postJson('/api/attendance/clock-in')->assertCreated();
    }

    public function test_clock_in_twice_is_still_refused(): void
    {
        $this->seedHours();
        Sanctum::actingAs($this->staff);
        $this->at('10:00');

        $this->postJson('/api/attendance/clock-in')->assertCreated();
        $this->postJson('/api/attendance/clock-in')->assertStatus(422)->assertJsonValidationErrors(['attendance']);
    }

    // ───────────────────────── Clock-out ─────────────────────────

    public function test_clock_out_during_the_day_records_the_real_time(): void
    {
        $this->seedHours();
        Sanctum::actingAs($this->staff);

        $this->at('09:00');
        $this->postJson('/api/attendance/clock-in')->assertCreated();

        $this->at('13:30');
        $this->postJson('/api/attendance/clock-out')
            ->assertOk()
            ->assertJsonPath('data.duration_seconds', 16200)
            ->assertJsonPath('data.auto_clocked_out', false);
    }

    public function test_a_late_manual_clock_out_is_recorded_at_closing_time(): void
    {
        $this->seedHours();
        $this->openShift($this->staff, '20:00');
        Sanctum::actingAs($this->staff);

        // The scheduler has not run yet; the shift still ends at 22:00, not 22:45
        $this->at('22:45');
        $this->postJson('/api/attendance/clock-out')
            ->assertOk()
            ->assertJsonPath('data.duration_seconds', 2 * 3600);

        $this->assertSame('22:00', AttendanceRecord::first()->clock_out->format('H:i'));
    }

    // ───────────────────────── Automatic clock-out at closing time ─────────────────────────

    public function test_open_shifts_are_closed_at_22_00_for_every_staff_member(): void
    {
        $this->seedHours();
        Notification::fake();
        $other = User::factory()->staff()->create();
        $staffShift = $this->openShift($this->staff, '14:00');
        $otherShift = $this->openShift($other, '09:30');

        $this->at('21:59');
        $this->artisan('attendance:auto-clock-out')->assertSuccessful();
        $this->assertNull($staffShift->fresh()->clock_out);
        $this->assertNull($otherShift->fresh()->clock_out);

        $this->at('22:00');
        $this->artisan('attendance:auto-clock-out')->assertSuccessful();

        $staffShift = $staffShift->fresh();
        $this->assertSame('22:00:00', $staffShift->clock_out->format('H:i:s'));
        $this->assertSame(8 * 3600, $staffShift->duration_seconds);
        $this->assertTrue($staffShift->auto_clocked_out);

        $otherShift = $otherShift->fresh();
        $this->assertSame('22:00:00', $otherShift->clock_out->format('H:i:s'));
        $this->assertSame((int) (12.5 * 3600), $otherShift->duration_seconds);
        $this->assertTrue($otherShift->auto_clocked_out);

        Notification::assertSentTo($this->staff, ShiftAutoClosed::class);
        Notification::assertSentTo($other, ShiftAutoClosed::class);
        Notification::assertNotSentTo($this->admin, ShiftAutoClosed::class);
    }

    public function test_the_job_is_safe_to_repeat_and_does_not_touch_finished_shifts(): void
    {
        $this->seedHours();
        Notification::fake();
        $done = AttendanceRecord::create([
            'staff_id' => $this->staff->id,
            'clock_in' => $this->monday->copy()->setTime(9, 0),
            'clock_out' => $this->monday->copy()->setTime(12, 0),
            'duration_seconds' => 3 * 3600,
        ]);
        $open = $this->openShift($this->staff, '18:00');

        $this->at('22:30');
        $this->artisan('attendance:auto-clock-out')->assertSuccessful();
        $this->artisan('attendance:auto-clock-out')->assertSuccessful();

        $this->assertFalse($done->fresh()->auto_clocked_out);
        $this->assertSame('12:00', $done->fresh()->clock_out->format('H:i'));
        $this->assertSame('22:00', $open->fresh()->clock_out->format('H:i'), 'Closed at closing time, not at 22:30');
        $this->assertSame(4 * 3600, $open->fresh()->duration_seconds);
        Notification::assertSentToTimes($this->staff, ShiftAutoClosed::class, 1);
    }

    public function test_a_shift_forgotten_overnight_is_closed_at_closing_time_of_its_own_day(): void
    {
        $this->seedHours();
        $shift = $this->openShift($this->staff, '20:00');

        // The scheduler was down: it is already Tuesday morning
        $this->at('09:00', $this->monday->copy()->addDay());
        $this->artisan('attendance:auto-clock-out')->assertSuccessful();

        $shift = $shift->fresh();
        $this->assertSame($this->monday->toDateString().' 22:00:00', $shift->clock_out->format('Y-m-d H:i:s'));
        $this->assertSame(2 * 3600, $shift->duration_seconds, 'Only the time inside opening hours is recorded');
    }

    public function test_friday_shifts_close_at_19_00(): void
    {
        $this->seedHours();
        $friday = now()->next(Carbon::FRIDAY)->startOfDay();
        $shift = $this->openShift($this->staff, '15:00', $friday);

        $this->at('18:59', $friday);
        $this->artisan('attendance:auto-clock-out')->assertSuccessful();
        $this->assertNull($shift->fresh()->clock_out);

        $this->at('19:00', $friday);
        $this->artisan('attendance:auto-clock-out')->assertSuccessful();
        $this->assertSame('19:00', $shift->fresh()->clock_out->format('H:i'));
        $this->assertSame(4 * 3600, $shift->fresh()->duration_seconds);
    }

    public function test_a_day_marked_closed_ends_a_running_shift_at_once(): void
    {
        $this->seedHours();
        $shift = $this->openShift($this->staff, '09:00');
        OperatingHour::whereRaw('lower(day_of_week) = ?', ['monday'])->update(['is_closed' => true]);

        $this->at('10:00');
        $this->artisan('attendance:auto-clock-out')->assertSuccessful();

        $this->assertSame('10:00', $shift->fresh()->clock_out->format('H:i'));
        $this->assertTrue($shift->fresh()->auto_clocked_out);
    }

    public function test_hours_shortened_below_the_clock_in_never_give_negative_time(): void
    {
        $this->seedHours();
        $shift = $this->openShift($this->staff, '21:00');
        OperatingHour::whereRaw('lower(day_of_week) = ?', ['monday'])->update(['closing_time' => '20:00:00']);

        $this->at('21:30');
        $this->artisan('attendance:auto-clock-out')->assertSuccessful();

        $this->assertSame(0, $shift->fresh()->duration_seconds);
        $this->assertSame('21:00', $shift->fresh()->clock_out->format('H:i'));
    }

    public function test_without_configured_hours_a_forgotten_shift_ends_after_16_hours(): void
    {
        $shift = $this->openShift($this->staff, '06:00');

        $this->at('21:59');
        $this->artisan('attendance:auto-clock-out')->assertSuccessful();
        $this->assertNull($shift->fresh()->clock_out);

        $this->at('22:00');
        $this->artisan('attendance:auto-clock-out')->assertSuccessful();
        $this->assertSame(16 * 3600, $shift->fresh()->duration_seconds);
    }

    public function test_the_command_is_scheduled_every_minute(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->command, 'attendance:auto-clock-out'));

        $this->assertNotNull($event, 'attendance:auto-clock-out is registered in routes/console.php');
        $this->assertSame('* * * * *', $event->expression);
    }

    // ───────────────────────── Closed the moment anyone looks (no scheduler needed) ─────────────────────────

    public function test_an_open_shift_past_22_00_is_closed_when_the_staff_member_looks_at_it(): void
    {
        $this->seedHours();
        $shift = $this->openShift($this->staff, '18:00');
        Sanctum::actingAs($this->staff);

        // Nobody ran the scheduler; it is 23:15
        $this->at('23:15');
        $this->getJson('/api/attendance/current')->assertOk()->assertJsonPath('has_active_shift', false);

        $shift = $shift->fresh();
        $this->assertSame('22:00', $shift->clock_out->format('H:i'));
        $this->assertSame(4 * 3600, $shift->duration_seconds);
        $this->assertTrue($shift->auto_clocked_out);
    }

    public function test_yesterdays_forgotten_shift_does_not_block_todays_clock_in(): void
    {
        $this->seedHours();
        $this->openShift($this->staff, '20:00');
        Sanctum::actingAs($this->staff);

        $this->at('08:30', $this->monday->copy()->addDay());
        $this->postJson('/api/attendance/clock-in')->assertCreated();

        $this->assertSame(2, AttendanceRecord::where('staff_id', $this->staff->id)->count());
        $this->assertSame(1, AttendanceRecord::whereNull('clock_out')->count());
        $this->assertTrue(AttendanceRecord::orderBy('id')->first()->auto_clocked_out);
    }

    public function test_the_admin_never_sees_a_shift_still_running_after_closing_time(): void
    {
        $this->seedHours();
        $this->openShift($this->staff, '14:00');
        Sanctum::actingAs($this->admin);

        $this->at('22:20');
        $this->getJson('/api/attendance?open=1')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/admin/staff/{$this->staff->id}")
            ->assertOk()
            ->assertJsonPath('data.is_clocked_in', false)
            ->assertJsonPath('data.duration_seconds_this_month', 8 * 3600);
    }

    public function test_a_shift_before_closing_time_is_left_alone_when_looked_at(): void
    {
        $this->seedHours();
        $shift = $this->openShift($this->staff, '18:00');
        Sanctum::actingAs($this->staff);

        $this->at('21:59');
        $this->getJson('/api/attendance/current')->assertOk()->assertJsonPath('has_active_shift', true);
        $this->assertNull($shift->fresh()->clock_out);
    }

    // ───────────────────────── What people see ─────────────────────────

    public function test_the_attendance_list_and_current_shift_show_the_automatic_close(): void
    {
        $this->seedHours();
        Notification::fake();
        $this->openShift($this->staff, '19:00');
        $this->at('22:00');
        $this->artisan('attendance:auto-clock-out')->assertSuccessful();

        Sanctum::actingAs($this->staff);
        $this->getJson('/api/attendance')
            ->assertOk()
            ->assertJsonPath('data.0.auto_clocked_out', true)
            ->assertJsonPath('data.0.is_open', false);
        $this->getJson('/api/attendance/current')->assertOk()->assertJsonPath('has_active_shift', false);

        // The next morning the same person can clock in again
        $this->at('08:00', $this->monday->copy()->addDay());
        $this->postJson('/api/attendance/clock-in')->assertCreated();
    }

    public function test_the_staff_get_an_in_app_notice_when_clocked_out_automatically(): void
    {
        $this->seedHours();
        $this->openShift($this->staff, '20:00');
        $this->at('22:00');
        $this->artisan('attendance:auto-clock-out')->assertSuccessful();

        Sanctum::actingAs($this->staff);
        $this->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('data.0.type', 'shift_auto_closed')
            ->assertJsonPath('meta.unread_count', 1);
    }

    public function test_the_admin_reviews_staff_shifts_only_and_old_admin_shifts_are_left_out(): void
    {
        $this->seedHours();
        $month = now()->startOfMonth();
        AttendanceRecord::create(['staff_id' => $this->staff->id, 'clock_in' => $month->copy()->addHours(9), 'clock_out' => $month->copy()->addHours(11), 'duration_seconds' => 7200]);
        // A shift recorded for an admin before attendance became staff-only
        AttendanceRecord::create(['staff_id' => $this->admin->id, 'clock_in' => $month->copy()->addHours(9), 'clock_out' => $month->copy()->addHours(10), 'duration_seconds' => 3600]);

        Sanctum::actingAs($this->admin);

        $this->getJson('/api/attendance')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.staff_id', $this->staff->id);
    }

    public function test_the_admin_still_sees_shifts_of_deleted_staff(): void
    {
        $gone = User::factory()->staff()->create();
        AttendanceRecord::create(['staff_id' => $gone->id, 'clock_in' => $this->monday->copy()->setTime(9, 0), 'clock_out' => $this->monday->copy()->setTime(10, 0), 'duration_seconds' => 3600]);
        $gone->delete();

        Sanctum::actingAs($this->admin);
        $this->getJson('/api/attendance')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_students_still_cannot_use_attendance(): void
    {
        $this->seedHours();
        $this->at('10:00');
        Sanctum::actingAs(User::factory()->student()->create());

        $this->postJson('/api/attendance/clock-in')->assertForbidden();
        $this->postJson('/api/attendance/clock-out')->assertForbidden();
        $this->getJson('/api/attendance/current')->assertForbidden();
        $this->getJson('/api/attendance')->assertForbidden();
    }
}
