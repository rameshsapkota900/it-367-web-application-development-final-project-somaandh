<?php

namespace Tests\Feature;

use App\Http\Middleware\RunDueJobs;
use App\Models\AttendanceRecord;
use App\Models\Booking;
use App\Models\Machine;
use App\Models\MachineIssue;
use App\Models\OperatingHour;
use App\Models\Setting;
use App\Models\SpecialClosure;
use App\Models\Strike;
use App\Models\User;
use App\Notifications\CheckInWindowOpen;
use App\Notifications\StrikeIssued;
use App\Services\SettingsService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The check-in window as the student sees it, missed check-ins handled on time
 * without a scheduler, and the clean demo seed.
 */
class LiveCheckInTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private Machine $dryer;

    private Carbon $day;

    protected function setUp(): void
    {
        parent::setUp();

        $this->student = User::factory()->student()->create();
        $this->dryer = Machine::factory()->dryer()->create(['machine_number' => 'DR-01', 'cycle_minutes' => 45, 'status' => 'available']);
        $this->day = now()->next(Carbon::WEDNESDAY)->startOfDay();
    }

    /** DR-01 from 17:15 to 18:00, as in the student's report */
    private function booking(array $overrides = []): Booking
    {
        return Booking::factory()->create($overrides + [
            'student_id' => $this->student->id,
            'machine_id' => $this->dryer->id,
            'booking_date' => $this->day->toDateString(),
            'start_time' => '17:15:00',
            'end_time' => '18:00:00',
            'status' => 'confirmed',
        ]);
    }

    private function at(string $time): void
    {
        $this->travelTo($this->day->copy()->setTimeFromTimeString($time));
    }

    private function enablePolicy(): void
    {
        app(SettingsService::class)->update(['no_show_policy_enabled' => true]);
    }

    // ───────────────────────── The window in the API ─────────────────────────

    public function test_each_booking_says_where_it_is_in_its_check_in_window(): void
    {
        $booking = $this->booking();
        Sanctum::actingAs($this->student);

        $state = function (string $time) use ($booking) {
            $this->at($time);

            return $this->getJson("/api/bookings/{$booking->id}")->assertOk()->json('data');
        };

        $this->assertSame('upcoming', $state('17:04:59')['check_in_state']);
        $this->assertSame('open', $state('17:05:00')['check_in_state']);
        $this->assertSame('open', $state('17:25:00')['check_in_state']);

        $closed = $state('17:25:01');
        $this->assertSame('closed', $closed['check_in_state']);
        $this->assertStringStartsWith($this->day->toDateString().'T17:05:00', $closed['check_in_opens_at']);
        $this->assertStringStartsWith($this->day->toDateString().'T17:25:00', $closed['check_in_closes_at']);
    }

    public function test_the_window_follows_the_admin_setting(): void
    {
        app(SettingsService::class)->update(['check_in_before_minutes' => 30, 'check_in_after_minutes' => 5]);
        $booking = $this->booking();
        Sanctum::actingAs($this->student);

        $this->at('16:50');
        $this->getJson("/api/bookings/{$booking->id}")
            ->assertJsonPath('data.check_in_state', 'open')
            ->assertJsonPath('data.check_in_closes_at', fn ($v) => str_contains($v, 'T17:20:00'));
    }

    public function test_check_in_does_not_apply_to_bookings_that_are_not_waiting(): void
    {
        Sanctum::actingAs($this->student);
        $this->at('17:10');

        foreach (['in_progress', 'completed', 'cancelled', 'no_show'] as $status) {
            $booking = $this->booking(['status' => $status, 'start_time' => '09:00:00', 'end_time' => '09:45:00', 'booking_date' => $this->day->copy()->subDays(['in_progress' => 0, 'completed' => 1, 'cancelled' => 2, 'no_show' => 3][$status])->toDateString()]);
            $this->getJson("/api/bookings/{$booking->id}")->assertOk()->assertJsonPath('data.check_in_state', null);
        }
    }

    // ───────────────────────── The QR code stops working after the window ─────────────────────────

    public function test_the_qr_code_is_refused_ten_minutes_after_the_start(): void
    {
        $this->booking();
        Sanctum::actingAs($this->student);
        $scan = fn () => $this->postJson('/api/check-in', ['machine_number' => 'DR-01', 'token' => $this->dryer->qr_token]);

        $this->at('17:04');
        $scan()->assertStatus(422)->assertJsonPath('errors.token.0', 'Check-in opens at 17:05.');

        $this->at('17:26');
        $scan()->assertStatus(422)->assertJsonPath('errors.token.0', 'The check-in window closed at 17:25. Ask the staff for help.');
    }

    public function test_the_qr_code_works_inside_the_window(): void
    {
        $this->booking();
        Sanctum::actingAs($this->student);

        $this->at('17:24');
        $this->postJson('/api/check-in', ['machine_number' => 'DR-01', 'token' => $this->dryer->qr_token])
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress');
    }

    public function test_the_machine_shows_in_use_after_an_early_check_in_and_stays_so_while_the_jobs_run(): void
    {
        config(['laundry.run_jobs_on_requests' => true]);
        $this->booking(); // 17:15 to 18:00
        $admin = User::factory()->admin()->create();

        // Checked in at 17:08, seven minutes before the start
        $this->at('17:08');
        Sanctum::actingAs($this->student);
        $this->postJson('/api/check-in', ['machine_number' => 'DR-01', 'token' => $this->dryer->qr_token])->assertOk();

        // Jobs run on the next requests (the student's page keeps asking): the machine must not be freed
        Cache::flush();
        $this->getJson('/api/bookings')->assertOk()->assertJsonPath('data.0.status', 'in_progress');
        $this->assertSame('in_use', $this->dryer->fresh()->status);

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($admin);
        Cache::flush();
        $this->getJson('/api/machines')->assertOk()->assertJsonPath('data.0.status', 'in_use');
    }

    // ───────────────────────── On time without a scheduler ─────────────────────────

    public function test_a_missed_check_in_is_handled_on_the_next_request_with_a_warning(): void
    {
        config(['laundry.run_jobs_on_requests' => true]);
        $this->enablePolicy();
        Notification::fake();
        $booking = $this->booking();
        Sanctum::actingAs($this->student);

        // Still inside the window: nothing happens
        $this->at('17:20');
        $this->getJson('/api/bookings')->assertOk()->assertJsonPath('data.0.status', 'confirmed');
        Notification::assertNotSentTo($this->student, StrikeIssued::class);

        // Ten minutes after the start: the very next request releases the booking and warns the student
        Cache::flush();
        $this->at('17:26');
        $this->getJson('/api/bookings')->assertOk()->assertJsonPath('data.0.status', 'no_show');

        $this->assertSame('no_show', $booking->fresh()->status);
        $this->assertSame(1, $this->student->strikes()->count());
        Notification::assertSentTo($this->student, StrikeIssued::class, fn ($n) => $n->count === 1 && ! $n->isFinal());
    }

    public function test_the_check_in_now_notice_is_sent_when_the_window_opens(): void
    {
        config(['laundry.run_jobs_on_requests' => true]);
        $this->enablePolicy();
        Notification::fake();
        $this->booking();
        Sanctum::actingAs($this->student);

        $this->at('17:06');
        $this->getJson('/api/notifications')->assertOk();

        Notification::assertSentTo($this->student, CheckInWindowOpen::class);
    }

    public function test_the_jobs_run_at_most_every_few_seconds(): void
    {
        config(['laundry.run_jobs_on_requests' => true]);
        $this->enablePolicy();
        Notification::fake();
        $this->booking();
        Sanctum::actingAs($this->student);

        $this->at('17:20');
        $this->getJson('/api/bookings')->assertOk(); // runs the jobs (nothing to do yet)

        // A request a moment later does not run them again, so the booking is untouched...
        $this->travelTo($this->day->copy()->setTime(17, 26));
        Cache::put('laundry:due-jobs', true, 15);
        $this->getJson('/api/bookings')->assertJsonPath('data.0.status', 'confirmed');

        // ...but once the pause is over the next request does
        Cache::forget('laundry:due-jobs');
        $this->getJson('/api/bookings')->assertJsonPath('data.0.status', 'no_show');
    }

    public function test_saving_the_settings_takes_effect_at_once(): void
    {
        config(['laundry.run_jobs_on_requests' => true]);
        Notification::fake();
        $booking = $this->booking();
        $admin = User::factory()->admin()->create();

        // The policy is off, so a missed check-in is left alone
        $this->at('17:26');
        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/settings')->assertOk();
        $this->assertSame('confirmed', $booking->fresh()->status);

        // The moment the admin saves the switch, the missed booking is handled: no waiting for the next run
        Cache::put('laundry:due-jobs', true, 60);
        $this->putJson('/api/admin/settings', ['no_show_policy_enabled' => true])
            ->assertOk()
            ->assertJsonPath('data.no_show_policy_enabled', true);

        $this->assertSame('no_show', $booking->fresh()->status);
        Notification::assertSentTo($this->student, StrikeIssued::class);
    }

    public function test_a_changed_check_in_window_applies_to_the_very_next_request(): void
    {
        $admin = User::factory()->admin()->create();
        $this->booking();
        $this->at('17:20');
        Sanctum::actingAs($admin);

        $this->putJson('/api/admin/settings', ['check_in_before_minutes' => 20])->assertOk();
        $this->assertSame(20, app(SettingsService::class)->int('check_in_before_minutes'));

        Sanctum::actingAs($this->student);
        $this->getJson('/api/bookings')->assertOk()->assertJsonPath('data.0.check_in_state', 'open');
    }

    public function test_nothing_runs_on_requests_when_switched_off(): void
    {
        config(['laundry.run_jobs_on_requests' => false]);
        $this->enablePolicy();
        $this->booking();
        Sanctum::actingAs($this->student);

        $this->at('17:40');
        $this->getJson('/api/bookings')->assertJsonPath('data.0.status', 'confirmed');
    }

    public function test_a_failing_job_never_breaks_the_page(): void
    {
        config(['laundry.run_jobs_on_requests' => true]);
        Sanctum::actingAs($this->student);

        // Every job blows up (for example the database is briefly unavailable to it)
        Artisan::shouldReceive('call')
            ->times(count(RunDueJobs::JOBS))
            ->andThrow(new \RuntimeException('job failed'));

        $this->getJson('/api/machines')->assertOk();
    }

    // ───────────────────────── The clean seed ─────────────────────────

    public function test_the_demo_seed_has_only_two_students_one_staff_one_admin_and_the_machines(): void
    {
        User::query()->forceDelete();
        Machine::query()->forceDelete();

        $this->seed();
        $this->seed(); // running it twice changes nothing

        $this->assertSame(['admin@aiu.edu'], User::where('role', 'admin')->pluck('email')->all());
        $this->assertSame(['staff@aiu.edu'], User::where('role', 'staff')->pluck('email')->all());
        $this->assertEqualsCanonicalizing(['student@aiu.edu', 'student2@aiu.edu'], User::where('role', 'student')->pluck('email')->all());

        $this->assertSame(8, Machine::count());
        $this->assertSame(8, Machine::where('status', 'available')->count(), 'No machine starts in a fake "in use" or "maintenance" state');
        $this->assertSame(4, Machine::where('machine_type', 'washer')->count());
        $this->assertSame(7, OperatingHour::count());

        foreach ([Booking::class, Strike::class, AttendanceRecord::class, MachineIssue::class, SpecialClosure::class] as $model) {
            $this->assertSame(0, $model::count(), "{$model} has no sample rows");
        }

        $this->assertTrue(app(SettingsService::class)->bool('no_show_policy_enabled'), 'Seeded installs warn students who miss the check-in');
    }

    public function test_seeding_again_keeps_the_admins_no_show_choice(): void
    {
        app(SettingsService::class)->update(['no_show_policy_enabled' => false]);

        $this->seed();

        $this->assertFalse(app(SettingsService::class)->bool('no_show_policy_enabled'));
        $this->assertSame(1, Setting::where('key', 'no_show_policy_enabled')->count());
    }
}
