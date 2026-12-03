<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Booking;
use App\Models\Machine;
use App\Models\OperatingHour;
use App\Models\Strike;
use App\Models\User;
use App\Notifications\AppealReviewed;
use App\Notifications\BanLifted;
use App\Notifications\BookingBanIssued;
use App\Notifications\BookingCancelledBySystem;
use App\Services\AccountService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Everything an administrator can do, feature by feature: accounts, machines,
 * hours and holidays, booking rules, strikes and appeals and the dashboard numbers.
 */
class AdminFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staff;

    private User $student;

    private Machine $washer;

    private Carbon $monday;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->staff = User::factory()->staff()->create();
        $this->student = User::factory()->student()->create();
        $this->washer = Machine::factory()->washer()->create(['machine_number' => 'WM-01', 'cycle_minutes' => 30, 'status' => 'available']);
        $this->monday = now()->next(Carbon::MONDAY)->startOfDay();

        foreach (['monday', 'tuesday', 'wednesday', 'thursday', 'sunday'] as $day) {
            OperatingHour::create(['day_of_week' => $day, 'opening_time' => '08:00:00', 'closing_time' => '22:00:00', 'is_closed' => false]);
        }
        OperatingHour::create(['day_of_week' => 'friday', 'opening_time' => '08:00:00', 'closing_time' => '19:00:00', 'is_closed' => false]);
        OperatingHour::create(['day_of_week' => 'saturday', 'opening_time' => '19:00:00', 'closing_time' => '22:00:00', 'is_closed' => false]);

        Sanctum::actingAs($this->admin);
    }

    private function bookingAt(string $start, array $overrides = [], ?User $student = null): Booking
    {
        $startAt = $this->monday->copy()->setTimeFromTimeString($start);

        return Booking::factory()->create($overrides + [
            'student_id' => ($student ?? $this->student)->id,
            'machine_id' => $this->washer->id,
            'booking_date' => $startAt->toDateString(),
            'start_time' => $startAt->format('H:i:s'),
            'end_time' => $startAt->copy()->addMinutes(30)->format('H:i:s'),
            'status' => 'confirmed',
        ]);
    }

    private function staffPayload(array $overrides = []): array
    {
        return $overrides + ['name' => 'Nok Attendant', 'email' => 'nok@aiu.edu', 'phone' => '0812345678', 'employee_id' => 'E-100'];
    }

    // ───────────────────────── Access: only the admin gets in ─────────────────────────

    public function test_only_an_admin_can_reach_the_admin_endpoints(): void
    {
        $calls = [
            ['get', '/api/admin/staff'], ['get', '/api/admin/students'], ['get', '/api/admin/settings'],
            ['put', '/api/admin/settings'], ['post', '/api/admin/staff'],
        ];

        foreach ([$this->staff, $this->student] as $user) {
            Sanctum::actingAs($user);
            foreach ($calls as [$method, $url]) {
                $this->{$method.'Json'}($url, [])->assertForbidden();
            }
        }

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/admin/staff')->assertUnauthorized();
    }

    // ───────────────────────── Staff accounts ─────────────────────────

    public function test_admin_creates_staff_with_a_temporary_password_that_must_be_changed(): void
    {
        $created = $this->postJson('/api/admin/staff', $this->staffPayload(['email' => 'Nok@AIU.edu']))
            ->assertCreated()
            ->assertJsonPath('data.role', 'staff')
            ->assertJsonPath('data.email', 'nok@aiu.edu')
            ->assertJsonPath('data.must_change_password', true)
            ->assertJsonPath('meta.must_change_password', true);

        $temporary = $created->json('meta.temporary_password');
        $this->assertSame(12, strlen($temporary));

        // The staff member signs in with it, but can do nothing else until the password is replaced
        $this->app['auth']->forgetGuards();
        $token = $this->postJson('/api/login', ['email' => 'nok@aiu.edu', 'password' => $temporary])->assertOk()->json('token');

        $this->withToken($token)->getJson('/api/machines')->assertForbidden()->assertJsonPath('must_change_password', true);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/user')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->putJson('/api/user/password', [
            'current_password' => $temporary,
            'password' => 'NewSecret123',
            'password_confirmation' => 'NewSecret123',
        ])->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/machines')->assertOk();
    }

    public function test_admin_can_choose_the_staff_password_and_emails_cannot_repeat(): void
    {
        $this->postJson('/api/admin/staff', $this->staffPayload(['password' => 'Chosen123']))
            ->assertCreated()
            ->assertJsonPath('meta.temporary_password', null);

        // Same address with other capital letters, and an address already used by a student
        $this->postJson('/api/admin/staff', $this->staffPayload(['email' => 'NOK@aiu.edu']))->assertStatus(422)->assertJsonValidationErrors(['email']);
        $this->postJson('/api/admin/staff', $this->staffPayload(['email' => strtoupper($this->student->email)]))->assertStatus(422)->assertJsonValidationErrors(['email']);

        // Weak password and missing fields
        $this->postJson('/api/admin/staff', ['name' => 'X', 'email' => 'x@aiu.edu', 'password' => 'short'])->assertStatus(422)->assertJsonValidationErrors(['password']);
        $this->postJson('/api/admin/staff', [])->assertStatus(422)->assertJsonValidationErrors(['name', 'email']);
    }

    public function test_admin_lists_filters_and_searches_staff(): void
    {
        $inactive = User::factory()->staff()->create(['name' => 'Zed Away', 'is_active' => false, 'employee_id' => 'E-777']);
        $gone = User::factory()->staff()->create(['name' => 'Old Hand']);
        $gone->delete();

        $names = fn (string $query) => collect($this->getJson("/api/admin/staff{$query}")->assertOk()->json('data'))->pluck('name')->all();

        $this->assertContains($this->staff->name, $names(''));
        $this->assertNotContains('Old Hand', $names(''), 'Deleted accounts are hidden by default');
        $this->assertSame(['Zed Away'], $names('?status=deactivated'));
        $this->assertSame(['Old Hand'], $names('?status=deleted'));
        $this->assertContains('Old Hand', $names('?status=all'));
        $this->assertSame(['Zed Away'], $names('?search=E-777'));
        $this->assertSame([], $names('?search=nobody-has-this-name'));
        $this->assertNotContains($this->student->name, $names('?status=all'), 'Students never appear in the staff list');

        $this->getJson('/api/admin/staff?per_page=1')->assertOk()->assertJsonCount(1, 'data');
        $this->assertNotNull($inactive->id);
    }

    public function test_admin_edits_a_staff_member(): void
    {
        $other = User::factory()->staff()->create();

        $this->patchJson("/api/admin/staff/{$this->staff->id}", ['name' => 'Renamed', 'phone' => '0999', 'employee_id' => 'E-1', 'email' => 'Renamed@AIU.edu'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Renamed')
            ->assertJsonPath('data.email', 'renamed@aiu.edu');

        $this->patchJson("/api/admin/staff/{$this->staff->id}", ['email' => $other->email])->assertStatus(422)->assertJsonValidationErrors(['email']);
        $this->patchJson("/api/admin/staff/{$this->staff->id}", ['email' => strtoupper($other->email)])->assertStatus(422)->assertJsonValidationErrors(['email']);
        $this->patchJson("/api/admin/staff/{$this->staff->id}", ['email' => $this->staff->fresh()->email])->assertOk();

        // The role cannot be changed through this endpoint
        $this->patchJson("/api/admin/staff/{$this->staff->id}", ['role' => 'admin'])->assertOk();
        $this->assertSame('staff', $this->staff->fresh()->role);
    }

    public function test_deactivating_staff_blocks_sign_in_ends_the_shift_and_activating_restores_it(): void
    {
        $shift = AttendanceRecord::create(['staff_id' => $this->staff->id, 'clock_in' => now()->subHour(), 'clock_out' => null, 'duration_seconds' => null]);
        $token = $this->staff->createToken('api')->plainTextToken;

        $this->patchJson("/api/admin/staff/{$this->staff->id}/deactivate")->assertOk()->assertJsonPath('data.is_active', false);

        $this->assertSame(0, $this->staff->tokens()->count(), 'All tokens are revoked');
        $this->assertNotNull($shift->fresh()->clock_out, 'The open shift is closed');

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/login', ['email' => $this->staff->email, 'password' => 'password'])->assertForbidden();
        $this->withToken($token)->getJson('/api/user')->assertUnauthorized();

        Sanctum::actingAs($this->admin);
        $this->patchJson("/api/admin/staff/{$this->staff->id}/activate")->assertOk()->assertJsonPath('data.is_active', true);
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/login', ['email' => $this->staff->email, 'password' => 'password'])->assertOk();
    }

    public function test_admin_soft_deletes_and_restores_staff_and_the_history_stays(): void
    {
        AttendanceRecord::factory()->create(['staff_id' => $this->staff->id]);

        $this->deleteJson("/api/admin/staff/{$this->staff->id}")->assertNoContent();
        $this->assertSoftDeleted('users', ['id' => $this->staff->id]);
        $this->assertSame(1, AttendanceRecord::where('staff_id', $this->staff->id)->count(), 'Shift history is kept');

        $this->getJson("/api/admin/staff/{$this->staff->id}")->assertOk()->assertJsonPath('data.deleted_at', fn ($value) => $value !== null);
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/login', ['email' => $this->staff->email, 'password' => 'password'])->assertStatus(422);

        Sanctum::actingAs($this->admin);
        $this->patchJson("/api/admin/staff/{$this->staff->id}/restore")->assertOk()->assertJsonPath('data.deleted_at', null);
        $this->assertNull($this->staff->fresh()->deleted_at);
    }

    public function test_staff_detail_shows_shifts_and_hours_this_month(): void
    {
        AttendanceRecord::create(['staff_id' => $this->staff->id, 'clock_in' => now()->startOfMonth()->addHours(9), 'clock_out' => now()->startOfMonth()->addHours(12), 'duration_seconds' => 3 * 3600 + 60]);

        $this->getJson("/api/admin/staff/{$this->staff->id}")
            ->assertOk()
            ->assertJsonPath('data.duration_seconds_this_month', 3 * 3600 + 60)
            ->assertJsonPath('data.hours_this_month', 3.02)
            ->assertJsonPath('data.is_clocked_in', false)
            ->assertJsonCount(1, 'data.recent_shifts');
    }

    public function test_the_staff_and_student_routes_do_not_mix_roles_up(): void
    {
        $this->getJson("/api/admin/staff/{$this->student->id}")->assertNotFound();
        $this->getJson("/api/admin/students/{$this->staff->id}")->assertNotFound();
        $this->deleteJson("/api/admin/staff/{$this->student->id}")->assertNotFound();
        $this->patchJson("/api/admin/students/{$this->staff->id}/deactivate")->assertNotFound();
        // A staff member cannot be banned from booking: only students can be disciplined
        $this->postJson("/api/admin/students/{$this->staff->id}/ban", ['days' => 3, 'reason' => 'x'])->assertForbidden();

        // An administrator cannot be managed through either route
        $this->deleteJson("/api/admin/staff/{$this->admin->id}")->assertNotFound();
    }

    public function test_an_admin_cannot_remove_themselves_or_the_last_active_admin(): void
    {
        $service = app(AccountService::class);

        try {
            $service->deactivate($this->admin, $this->admin);
            $this->fail('An admin must not deactivate themselves');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('your own account', $e->errors()['user'][0]);
        }

        // Another admin who is deactivated cannot act, but the rule still protects the last active one
        $second = User::factory()->admin()->create(['is_active' => false]);

        try {
            $service->delete($this->admin, $second);
            $this->fail('The last active admin must stay');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('last active admin', $e->errors()['user'][0]);
        }

        $this->assertNull($this->admin->fresh()->deleted_at);
    }

    // ───────────────────────── Student accounts ─────────────────────────

    public function test_admin_lists_students_by_standing(): void
    {
        $warned = User::factory()->student()->create(['name' => 'Warned One']);
        Strike::factory()->create(['user_id' => $warned->id]);
        $banned = User::factory()->student()->create(['name' => 'Banned One', 'banned_until' => now()->addDays(3), 'ban_reason' => 'x']);

        $names = fn (string $query) => collect($this->getJson("/api/admin/students{$query}")->assertOk()->json('data'))->pluck('name')->all();

        $this->assertSame(['Banned One'], $names('?standing=banned'));
        $this->assertSame(['Warned One'], $names('?standing=warned'));
        $good = $names('?standing=good');
        $this->assertContains($this->student->name, $good);
        $this->assertNotContains('Warned One', $good);
        $this->assertNotContains('Banned One', $good);
        $this->assertSame([$this->student->name], $names('?search='.urlencode($this->student->name)));
        $this->assertNotContains($this->staff->name, $names('?status=all'));
        $this->assertNotNull($banned->id);
    }

    public function test_student_detail_shows_standing_bookings_and_strikes(): void
    {
        $this->bookingAt('10:00');
        $this->bookingAt('11:00', ['status' => 'no_show']);
        Strike::factory()->create(['user_id' => $this->student->id]);

        $this->getJson("/api/admin/students/{$this->student->id}")
            ->assertOk()
            ->assertJsonPath('data.standing.level', 'warning')
            ->assertJsonPath('data.standing.counting_strikes', 1)
            ->assertJsonPath('data.no_show_count', 1)
            ->assertJsonCount(2, 'data.recent_bookings')
            ->assertJsonCount(1, 'data.strikes');
    }

    public function test_admin_edits_a_student_and_the_email_stays_unique_ignoring_case(): void
    {
        $other = User::factory()->student()->create();

        $this->patchJson("/api/admin/students/{$this->student->id}", ['name' => 'New Name', 'phone' => '0877777777'])
            ->assertOk()
            ->assertJsonPath('data.name', 'New Name')
            ->assertJsonPath('data.phone', '0877777777');

        $this->patchJson("/api/admin/students/{$this->student->id}", ['email' => strtoupper($other->email)])->assertStatus(422)->assertJsonValidationErrors(['email']);
    }

    public function test_admin_bans_a_student_which_cancels_bookings_without_a_strike(): void
    {
        Notification::fake();
        $booking = $this->bookingAt('15:00');

        $this->postJson("/api/admin/students/{$this->student->id}/ban", ['days' => 5, 'reason' => 'Damaged a machine'])
            ->assertOk()
            ->assertJsonPath('data.is_banned', true)
            ->assertJsonPath('data.ban_reason', 'Damaged a machine');

        $this->assertSame('cancelled_by_system', $booking->fresh()->status);
        $this->assertSame(0, Strike::count());
        Notification::assertSentTo($this->student, BookingBanIssued::class);
        Notification::assertSentTo($this->student, BookingCancelledBySystem::class);

        // The student cannot book while banned
        Sanctum::actingAs($this->student);
        $this->postJson('/api/bookings', ['machine_id' => $this->washer->id, 'booking_date' => $this->monday->toDateString(), 'start_time' => '16:00'])
            ->assertStatus(422)->assertJsonValidationErrors(['student_id']);

        // The ban shows in the student's own standing
        $this->getJson('/api/me/standing')->assertOk()->assertJsonPath('data.level', 'banned');
    }

    public function test_the_ban_form_is_validated(): void
    {
        foreach ([[], ['days' => 0, 'reason' => 'x'], ['days' => 366, 'reason' => 'x'], ['days' => 'abc', 'reason' => 'x'], ['days' => 3]] as $payload) {
            $this->postJson("/api/admin/students/{$this->student->id}/ban", $payload)->assertStatus(422);
        }

        $this->postJson("/api/admin/students/{$this->student->id}/ban", ['days' => 365, 'reason' => 'x'])->assertOk();
    }

    public function test_admin_lifts_a_ban_and_the_student_is_told(): void
    {
        Notification::fake();
        $this->student->update(['banned_until' => now()->addDays(4), 'ban_reason' => 'test']);

        $this->postJson("/api/admin/students/{$this->student->id}/unban")
            ->assertOk()
            ->assertJsonPath('data.is_banned', false);

        $this->assertNull($this->student->fresh()->banned_until);
        Notification::assertSentTo($this->student, BanLifted::class);
    }

    public function test_admin_deactivates_deletes_and_restores_a_student(): void
    {
        $booking = $this->bookingAt('15:00');

        $this->patchJson("/api/admin/students/{$this->student->id}/deactivate")->assertOk();
        $this->assertSame('cancelled_by_system', $booking->fresh()->status);
        $this->patchJson("/api/admin/students/{$this->student->id}/activate")->assertOk();

        $this->deleteJson("/api/admin/students/{$this->student->id}")->assertNoContent();
        $this->assertSoftDeleted('users', ['id' => $this->student->id]);
        $this->patchJson("/api/admin/students/{$this->student->id}/restore")->assertOk();
        $this->assertNull($this->student->fresh()->deleted_at);
    }

    // ───────────────────────── Machines ─────────────────────────

    public function test_admin_adds_a_washer_with_capacity_cycle_and_price(): void
    {
        $this->postJson('/api/machines', ['machine_number' => 'WM-12', 'machine_type' => 'washer', 'capacity_kg' => 12, 'price' => 40, 'cycle_minutes' => 30])
            ->assertCreated()
            ->assertJsonPath('data.capacity_kg', 12)
            ->assertJsonPath('data.cycle_minutes', 30)
            ->assertJsonPath('data.price', 40)
            ->assertJsonPath('data.status', 'available')
            ->assertJsonStructure(['data' => ['qr_token', 'check_in_url']]);

        $this->postJson('/api/machines', ['machine_number' => 'DR-05', 'machine_type' => 'dryer', 'capacity_kg' => 10, 'price' => 30.5, 'cycle_minutes' => 45])
            ->assertCreated()
            ->assertJsonPath('data.price', 30.5);
    }

    public function test_the_machine_form_is_validated(): void
    {
        $valid = ['machine_number' => 'WM-20', 'machine_type' => 'washer', 'capacity_kg' => 12, 'price' => 40, 'cycle_minutes' => 30];

        foreach ([
            ['machine_number' => ''], ['machine_number' => 'WM-01'], ['machine_type' => 'toaster'], ['capacity_kg' => 0], ['capacity_kg' => 51],
            ['price' => -1], ['price' => 1000], ['cycle_minutes' => 5], ['cycle_minutes' => 181], ['cycle_minutes' => 32], ['status' => 'broken'],
        ] as $bad) {
            $this->postJson('/api/machines', $bad + $valid)->assertStatus(422);
        }

        $this->postJson('/api/machines', $valid)->assertCreated();
    }

    public function test_admin_edits_every_detail_of_a_machine(): void
    {
        $this->putJson("/api/machines/{$this->washer->id}", [
            'machine_number' => 'WM-77', 'machine_type' => 'dryer', 'capacity_kg' => 15, 'price' => 55, 'cycle_minutes' => 60, 'status' => 'maintenance',
        ])
            ->assertOk()
            ->assertJsonPath('data.machine_number', 'WM-77')
            ->assertJsonPath('data.machine_type', 'dryer')
            ->assertJsonPath('data.cycle_minutes', 60)
            ->assertJsonPath('data.status', 'maintenance');
    }

    public function test_staff_can_change_only_the_status_of_a_machine(): void
    {
        Sanctum::actingAs($this->staff);

        foreach (['machine_number' => 'HACK-1', 'price' => 0, 'capacity_kg' => 1, 'cycle_minutes' => 10, 'machine_type' => 'dryer'] as $field => $value) {
            $this->patchJson("/api/machines/{$this->washer->id}", [$field => $value])->assertForbidden();
        }

        // Retiring a machine is an admin decision
        $this->patchJson("/api/machines/{$this->washer->id}", ['status' => 'out_of_service'])->assertStatus(422)->assertJsonValidationErrors(['status']);

        $this->patchJson("/api/machines/{$this->washer->id}", ['status' => 'maintenance'])->assertOk()->assertJsonPath('data.status', 'maintenance');
        $this->patchJson("/api/machines/{$this->washer->id}", ['status' => 'available'])->assertOk();

        $fresh = $this->washer->fresh();
        $this->assertSame('WM-01', $fresh->machine_number);
        $this->assertSame(30, (int) $fresh->cycle_minutes);

        Sanctum::actingAs($this->admin);
        $this->patchJson("/api/machines/{$this->washer->id}", ['status' => 'out_of_service'])->assertOk()->assertJsonPath('data.status', 'out_of_service');
    }

    public function test_the_number_of_a_deleted_machine_can_be_used_again(): void
    {
        $this->deleteJson("/api/machines/{$this->washer->id}")->assertNoContent();

        $this->postJson('/api/machines', ['machine_number' => 'WM-01', 'machine_type' => 'washer', 'capacity_kg' => 8, 'price' => 30, 'cycle_minutes' => 40])
            ->assertCreated()
            ->assertJsonPath('data.machine_number', 'WM-01');

        // Two current machines still cannot share a number
        $this->postJson('/api/machines', ['machine_number' => 'WM-01', 'machine_type' => 'washer', 'capacity_kg' => 8, 'price' => 30, 'cycle_minutes' => 40])
            ->assertStatus(422)->assertJsonValidationErrors(['machine_number']);

        // A machine can also be renamed to the number of a deleted one
        $other = Machine::factory()->washer()->create(['machine_number' => 'WM-50']);
        $this->deleteJson("/api/machines/{$other->id}")->assertNoContent();
        $this->patchJson('/api/machines/'.Machine::where('machine_number', 'WM-01')->value('id'), ['machine_number' => 'WM-50'])->assertOk();
    }

    public function test_deleting_a_machine_cancels_its_bookings_without_a_strike(): void
    {
        Notification::fake();
        $booking = $this->bookingAt('16:00');

        $this->deleteJson("/api/machines/{$this->washer->id}")->assertNoContent();

        $this->assertSoftDeleted('machines', ['id' => $this->washer->id]);
        $this->assertSame('cancelled_by_system', $booking->fresh()->status);
        $this->assertSame(0, Strike::count());
        Notification::assertSentTo($this->student, BookingCancelledBySystem::class);
        $this->getJson("/api/machines/{$this->washer->id}")->assertNotFound();
    }

    public function test_regenerating_the_qr_code_stops_the_old_one_working(): void
    {
        $old = $this->washer->qr_token;
        $this->bookingAt('10:00');
        $this->travelTo($this->monday->copy()->setTime(9, 55));

        $new = $this->postJson("/api/machines/{$this->washer->id}/qr-token")->assertOk()->json('data.qr_token');
        $this->assertNotSame($old, $new);

        Sanctum::actingAs($this->student);
        $this->postJson('/api/check-in', ['machine_number' => 'WM-01', 'token' => $old])->assertStatus(422)->assertJsonValidationErrors(['token']);
        $this->postJson('/api/check-in', ['machine_number' => 'WM-01', 'token' => $new])->assertOk()->assertJsonPath('data.status', 'in_progress');
    }

    public function test_only_the_admin_sees_the_qr_secret(): void
    {
        $this->getJson("/api/machines/{$this->washer->id}")->assertJsonPath('data.qr_token', $this->washer->qr_token);

        foreach ([$this->staff, $this->student] as $user) {
            Sanctum::actingAs($user);
            $this->getJson("/api/machines/{$this->washer->id}")->assertOk()->assertJsonMissingPath('data.qr_token')->assertJsonMissingPath('data.check_in_url');
            $this->postJson("/api/machines/{$this->washer->id}/qr-token")->assertForbidden();
        }
    }

    // ───────────────────────── Opening hours and holidays ─────────────────────────

    public function test_admin_changes_opening_hours_and_bookings_that_no_longer_fit_are_cancelled(): void
    {
        Notification::fake();
        $early = $this->bookingAt('09:00');
        $late = $this->bookingAt('21:00');
        $hour = OperatingHour::whereRaw('lower(day_of_week) = ?', ['monday'])->first();

        $this->putJson("/api/operating-hours/{$hour->id}", ['opening_time' => '10:00', 'closing_time' => '20:00', 'is_closed' => false])
            ->assertOk()
            ->assertJsonPath('meta.cancelled_bookings', 2);

        $this->assertSame('cancelled_by_system', $early->fresh()->status);
        $this->assertSame('cancelled_by_system', $late->fresh()->status);
        $this->assertSame(0, Strike::count());
        Notification::assertSentToTimes($this->student, BookingCancelledBySystem::class, 2);
    }

    public function test_the_hours_form_is_validated(): void
    {
        $hour = OperatingHour::whereRaw('lower(day_of_week) = ?', ['monday'])->first();

        $this->putJson("/api/operating-hours/{$hour->id}", ['opening_time' => '20:00', 'closing_time' => '10:00', 'is_closed' => false])->assertStatus(422)->assertJsonValidationErrors(['closing_time']);
        $this->putJson("/api/operating-hours/{$hour->id}", ['opening_time' => '25:00', 'closing_time' => '26:00', 'is_closed' => false])->assertStatus(422);
        $this->putJson("/api/operating-hours/{$hour->id}", ['opening_time' => '08:00'])->assertStatus(422);
        $this->putJson("/api/operating-hours/{$hour->id}", ['opening_time' => '08:00', 'closing_time' => '22:00', 'is_closed' => true])->assertOk();
    }

    public function test_a_holiday_with_a_reason_cancels_bookings_and_deleting_it_opens_the_room_again(): void
    {
        Notification::fake();
        $booking = $this->bookingAt('10:00');
        $payload = [
            'closure_name' => 'Founders Day', 'reason' => 'University holiday', 'type' => 'holiday',
            'start_day' => $this->monday->toDateString(), 'start_time' => '00:00', 'end_day' => $this->monday->toDateString(), 'end_time' => '23:59',
        ];

        $this->postJson('/api/special-closures/preview', $payload)->assertOk();
        $id = $this->postJson('/api/special-closures', $payload)->assertCreated()->assertJsonPath('meta.cancelled_bookings', 1)->json('data.id');

        $this->assertSame('cancelled_by_system', $booking->fresh()->status);
        $this->assertSame(0, Strike::count());

        Sanctum::actingAs($this->student);
        $book = fn () => $this->postJson('/api/bookings', ['machine_id' => $this->washer->id, 'booking_date' => $this->monday->toDateString(), 'start_time' => '12:00']);
        $book()->assertStatus(422)->assertJsonPath('errors.booking_date.0', fn ($m) => str_contains($m, 'Founders Day') && str_contains($m, 'University holiday'));

        Sanctum::actingAs($this->admin);
        $this->deleteJson("/api/special-closures/{$id}")->assertNoContent();

        Sanctum::actingAs($this->student);
        $book()->assertCreated();
    }

    // ───────────────────────── Booking rules (settings) ─────────────────────────

    public function test_admin_reads_every_rule_with_its_current_value(): void
    {
        $this->getJson('/api/admin/settings')
            ->assertOk()
            ->assertJsonPath('data.max_active_bookings', 2)
            ->assertJsonPath('data.cancellation_cutoff_minutes', 30)
            ->assertJsonPath('data.book_ahead_days', 7)
            ->assertJsonPath('data.start_time_step_minutes', 15)
            ->assertJsonPath('data.strikes_before_ban', 3)
            ->assertJsonPath('data.ban_days', 7)
            ->assertJsonPath('data.no_show_policy_enabled', false);
    }

    public function test_the_settings_form_is_validated(): void
    {
        foreach ([
            [], ['unknown_setting' => 1], ['max_active_bookings' => 0], ['max_active_bookings' => 11], ['book_ahead_days' => 61], ['start_time_step_minutes' => 7],
            ['check_in_after_minutes' => 0], ['strikes_before_ban' => 0], ['ban_days' => 366], ['reminder_minutes' => 4], ['no_show_policy_enabled' => 'maybe'],
        ] as $bad) {
            $this->putJson('/api/admin/settings', $bad)->assertStatus(422);
        }
    }

    public function test_settings_cannot_contradict_each_other(): void
    {
        // The limit during a final warning may not exceed the normal limit
        $this->putJson('/api/admin/settings', ['max_active_bookings_on_final_warning' => 5])->assertStatus(422)->assertJsonValidationErrors(['max_active_bookings_on_final_warning']);
        $this->putJson('/api/admin/settings', ['max_active_bookings' => 1])->assertOk();
        $this->putJson('/api/admin/settings', ['max_active_bookings' => 1, 'max_active_bookings_on_final_warning' => 1])->assertOk();

        // The reminder must come before check-in opens
        $this->putJson('/api/admin/settings', ['reminder_minutes' => 5, 'check_in_before_minutes' => 20])->assertStatus(422)->assertJsonValidationErrors(['reminder_minutes']);
        $this->putJson('/api/admin/settings', ['reminder_minutes' => 30, 'check_in_before_minutes' => 20])->assertOk();
    }

    public function test_changed_settings_take_effect_at_once(): void
    {
        // Monday 07:00: "today" is open for booking and three days ahead is Thursday
        $this->travelTo($this->monday->copy()->setTime(7, 0));
        $this->putJson('/api/admin/settings', ['max_active_bookings' => 1, 'max_active_bookings_on_final_warning' => 1, 'book_ahead_days' => 2, 'cancellation_cutoff_minutes' => 120])
            ->assertOk()
            ->assertJsonPath('data.book_ahead_days', 2);

        $this->bookingAt('10:00');
        Sanctum::actingAs($this->student);

        // One booking is now the limit
        $this->postJson('/api/bookings', ['machine_id' => $this->washer->id, 'booking_date' => $this->monday->toDateString(), 'start_time' => '12:00'])
            ->assertStatus(422)->assertJsonValidationErrors(['student_id']);

        // Booking further ahead than two days is refused
        $this->postJson('/api/bookings', ['machine_id' => $this->washer->id, 'booking_date' => now()->addDays(3)->toDateString(), 'start_time' => '12:00'])
            ->assertStatus(422)->assertJsonValidationErrors(['booking_date']);

    }

    public function test_turning_the_no_show_policy_on_and_off(): void
    {
        $this->putJson('/api/admin/settings', ['no_show_policy_enabled' => true])->assertOk()->assertJsonPath('data.no_show_policy_enabled', true);

        Sanctum::actingAs($this->student);
        $this->getJson('/api/me/standing')->assertJsonPath('data.no_show_policy_enabled', true);

        Sanctum::actingAs($this->admin);
        $this->putJson('/api/admin/settings', ['no_show_policy_enabled' => false])->assertOk()->assertJsonPath('data.no_show_policy_enabled', false);
    }

    // ───────────────────────── Strikes and appeals ─────────────────────────

    public function test_admin_lists_strikes_and_waives_one(): void
    {
        $strike = Strike::factory()->create(['user_id' => $this->student->id]);
        Strike::factory()->expired()->create(['user_id' => $this->student->id]);

        $this->getJson('/api/strikes')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/strikes?state=active')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/strikes?user_id={$this->student->id}")->assertOk()->assertJsonCount(2, 'data');

        $this->patchJson("/api/strikes/{$strike->id}/waive", [])->assertStatus(422)->assertJsonValidationErrors(['reason']);
        $this->patchJson("/api/strikes/{$strike->id}/waive", ['reason' => 'Medical note'])->assertOk()->assertJsonPath('data.state', 'waived');
        $this->patchJson("/api/strikes/{$strike->id}/waive", ['reason' => 'Again'])->assertStatus(422);
    }

    public function test_approving_an_appeal_waives_the_strike_and_tells_the_student(): void
    {
        Notification::fake();
        $strike = Strike::factory()->create(['user_id' => $this->student->id]);

        Sanctum::actingAs($this->student);
        $appeal = $this->postJson("/api/strikes/{$strike->id}/appeal", ['message' => 'The machine was broken that day.'])->assertCreated()->json('data.id');

        Sanctum::actingAs($this->staff);
        $this->patchJson("/api/appeals/{$appeal}", ['status' => 'approved', 'review_note' => 'ok'])->assertForbidden();

        Sanctum::actingAs($this->admin);
        $this->getJson('/api/appeals?status=pending')->assertOk()->assertJsonCount(1, 'data');
        $this->patchJson("/api/appeals/{$appeal}", ['status' => 'maybe'])->assertStatus(422);
        $this->patchJson("/api/appeals/{$appeal}", ['status' => 'approved', 'review_note' => 'Verified with staff'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->assertNotNull($strike->fresh()->waived_at);
        $this->assertSame(0, $this->student->strikes()->counting()->count());
        Notification::assertSentTo($this->student, AppealReviewed::class);

        // An appeal is decided once
        $this->patchJson("/api/appeals/{$appeal}", ['status' => 'rejected', 'review_note' => 'changed my mind'])->assertStatus(422);
        $this->getJson('/api/appeals?status=pending')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_rejecting_an_appeal_keeps_the_strike(): void
    {
        $strike = Strike::factory()->create(['user_id' => $this->student->id]);
        Sanctum::actingAs($this->student);
        $appeal = $this->postJson("/api/strikes/{$strike->id}/appeal", ['message' => 'Please reconsider this strike.'])->json('data.id');

        Sanctum::actingAs($this->admin);
        $this->patchJson("/api/appeals/{$appeal}", ['status' => 'rejected', 'review_note' => 'The log shows no problem'])->assertOk()->assertJsonPath('data.status', 'rejected');

        $this->assertNull($strike->fresh()->waived_at);
        $this->assertSame(1, $this->student->strikes()->counting()->count());
    }

    public function test_reviewing_an_appeal_of_a_removed_student_does_not_fail(): void
    {
        $strike = Strike::factory()->create(['user_id' => $this->student->id]);
        Sanctum::actingAs($this->student);
        $appeal = $this->postJson("/api/strikes/{$strike->id}/appeal", ['message' => 'I was ill on that day.'])->json('data.id');

        $this->student->delete();

        Sanctum::actingAs($this->admin);
        $this->patchJson("/api/appeals/{$appeal}", ['status' => 'rejected', 'review_note' => 'No evidence'])->assertOk();
    }

    // ───────────────────────── Machine issues ─────────────────────────

    public function test_admin_sees_issue_reports_and_closes_them(): void
    {
        Sanctum::actingAs($this->staff);
        $id = $this->postJson("/api/machines/{$this->washer->id}/issues", ['description' => 'Door will not lock', 'severity' => 'medium'])->assertCreated()->json('data.id');

        Sanctum::actingAs($this->admin);
        $this->assertSame(1, $this->admin->unreadNotifications()->count());
        $this->getJson('/api/machine-issues?status=open')->assertOk()->assertJsonCount(1, 'data');
        $this->patchJson("/api/machine-issues/{$id}", ['status' => 'resolved', 'resolution_note' => 'Latch replaced'])->assertOk()->assertJsonPath('data.status', 'resolved');
        $this->getJson('/api/machine-issues?status=open')->assertOk()->assertJsonCount(0, 'data');
    }

    // ───────────────────────── Attendance and reports ─────────────────────────

    public function test_admin_sees_every_staff_shift_and_can_filter_them(): void
    {
        $other = User::factory()->staff()->create();
        AttendanceRecord::create(['staff_id' => $this->staff->id, 'clock_in' => $this->monday->copy()->setTime(9, 0), 'clock_out' => $this->monday->copy()->setTime(12, 0), 'duration_seconds' => 10800]);
        AttendanceRecord::create(['staff_id' => $other->id, 'clock_in' => $this->monday->copy()->subDays(10)->setTime(9, 0), 'clock_out' => $this->monday->copy()->subDays(10)->setTime(10, 0), 'duration_seconds' => 3600]);

        $this->getJson('/api/attendance')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson("/api/attendance?staff_id={$other->id}")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/attendance?date_from='.$this->monday->copy()->subDays(2)->toDateString())->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/attendance?date_to='.$this->monday->copy()->subDays(2)->toDateString())->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/attendance?date_from=nonsense')->assertStatus(422);
    }

    public function test_the_dashboard_summary_works_for_the_admin(): void
    {
        $this->bookingAt('09:00', ['status' => 'completed']);
        $this->bookingAt('10:00', ['status' => 'no_show']);
        $this->bookingAt('11:00');

        $this->getJson('/api/dashboard/summary')->assertOk()->assertJsonStructure(['data' => ['summary', 'machine_status_breakdown', 'machine_type_demand']]);
        $this->getJson('/api/dashboard/summary?refresh=1')->assertOk();
    }
}
