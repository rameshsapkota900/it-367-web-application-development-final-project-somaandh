<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\User;
use App\Notifications\StaffAccountCreated;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Phase 2: admin staff/student management, deactivation, soft delete,
 * forced password change, logout everywhere and login lock-out.
 */
class AccountManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    private function bearer(string $token): array
    {
        return ['Authorization' => "Bearer {$token}"];
    }

    public function test_admin_creates_staff_with_a_temporary_password_shown_once(): void
    {
        Notification::fake();
        Sanctum::actingAs($this->admin);

        $response = $this->postJson('/api/admin/staff', [
            'name' => 'Niran Attendant',
            'email' => 'niran@aiu.edu',
            'phone' => '0812345678',
        ])
            ->assertCreated()
            ->assertJsonPath('data.role', 'staff')
            ->assertJsonPath('data.must_change_password', true)
            ->assertJsonPath('meta.must_change_password', true);

        $this->assertNotEmpty($response->json('meta.temporary_password'));
        $staff = User::where('email', 'niran@aiu.edu')->first();
        $this->assertTrue($staff->must_change_password);
        Notification::assertSentTo($staff, StaffAccountCreated::class);
    }

    public function test_staff_must_change_temporary_password_before_anything_else(): void
    {
        Sanctum::actingAs($this->admin);
        $temporary = $this->postJson('/api/admin/staff', ['name' => 'New Staff', 'email' => 'new@aiu.edu'])->json('meta.temporary_password');

        $token = $this->postJson('/api/login', ['email' => 'new@aiu.edu', 'password' => $temporary])->assertOk()->json('token');
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/machines', $this->bearer($token))
            ->assertForbidden()
            ->assertJsonPath('must_change_password', true);

        $this->getJson('/api/user', $this->bearer($token))->assertOk();

        $this->putJson('/api/user/password', [
            'current_password' => 'wrong-password1',
            'password' => 'NewSecret123',
            'password_confirmation' => 'NewSecret123',
        ], $this->bearer($token))->assertStatus(422)->assertJsonValidationErrors(['current_password']);

        $this->putJson('/api/user/password', [
            'current_password' => $temporary,
            'password' => 'NewSecret123',
            'password_confirmation' => 'NewSecret123',
        ], $this->bearer($token))->assertOk()->assertJsonPath('user.must_change_password', false);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/machines', $this->bearer($token))->assertOk();
    }

    public function test_changing_password_signs_out_other_devices(): void
    {
        $user = User::factory()->student()->create(['password' => 'OldSecret123']);
        $phone = $user->createToken('phone')->plainTextToken;
        $laptop = $user->createToken('laptop')->plainTextToken;

        $this->putJson('/api/user/password', [
            'current_password' => 'OldSecret123',
            'password' => 'NewSecret456',
            'password_confirmation' => 'NewSecret456',
        ], $this->bearer($laptop))->assertOk();

        $this->assertSame(1, $user->tokens()->count(), 'Only the device that changed the password stays signed in');
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/user', $this->bearer($phone))->assertUnauthorized();
    }

    public function test_deactivated_staff_is_blocked_immediately_and_cannot_log_in(): void
    {
        $staff = User::factory()->staff()->create(['password' => 'Secret123']);
        $token = $staff->createToken('api')->plainTextToken;
        AttendanceRecord::create(['staff_id' => $staff->id, 'clock_in' => now()->subHours(2)]);

        Sanctum::actingAs($this->admin);
        $this->patchJson("/api/admin/staff/{$staff->id}/deactivate")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertSame(0, $staff->tokens()->count());
        $this->assertNotNull(AttendanceRecord::where('staff_id', $staff->id)->first()->clock_out, 'Open shift is closed');

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/user', $this->bearer($token))->assertUnauthorized();

        $this->postJson('/api/login', ['email' => $staff->email, 'password' => 'Secret123'])
            ->assertForbidden()
            ->assertJsonValidationErrors(['email']);

        Sanctum::actingAs($this->admin);
        $this->patchJson("/api/admin/staff/{$staff->id}/activate")->assertOk()->assertJsonPath('data.is_active', true);
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/login', ['email' => $staff->email, 'password' => 'Secret123'])->assertOk();
    }

    public function test_a_token_of_an_account_deactivated_elsewhere_is_rejected(): void
    {
        $staff = User::factory()->staff()->create();
        $token = $staff->createToken('api')->plainTextToken;
        $staff->update(['is_active' => false]); // e.g. changed directly in the database

        $this->getJson('/api/user', $this->bearer($token))
            ->assertForbidden()
            ->assertJsonPath('message', 'Your account has been deactivated. Contact the laundry office.');

        $this->assertSame(0, $staff->tokens()->count());
    }

    public function test_staff_can_be_edited_soft_deleted_and_restored(): void
    {
        $staff = User::factory()->staff()->create();
        Sanctum::actingAs($this->admin);

        $this->patchJson("/api/admin/staff/{$staff->id}", ['phone' => '0899999999', 'employee_id' => 'EMP-7'])
            ->assertOk()
            ->assertJsonPath('data.phone', '0899999999')
            ->assertJsonPath('data.employee_id', 'EMP-7');

        $this->deleteJson("/api/admin/staff/{$staff->id}")->assertNoContent();
        $this->assertSoftDeleted('users', ['id' => $staff->id]);

        $this->getJson('/api/admin/staff')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/admin/staff?status=deleted')->assertOk()->assertJsonCount(1, 'data');

        $this->patchJson("/api/admin/staff/{$staff->id}/restore")->assertOk();
        $this->assertNotSoftDeleted('users', ['id' => $staff->id]);
    }

    public function test_admin_cannot_remove_themselves_and_staff_routes_reject_students(): void
    {
        $student = User::factory()->student()->create();
        Sanctum::actingAs($this->admin);

        $this->patchJson("/api/admin/staff/{$student->id}/deactivate")->assertNotFound();
        $this->getJson("/api/admin/staff/{$student->id}")->assertNotFound();

        $this->patchJson("/api/admin/students/{$student->id}/deactivate")->assertOk();
    }

    public function test_non_admins_cannot_reach_admin_routes(): void
    {
        foreach ([User::factory()->staff()->create(), User::factory()->student()->create()] as $user) {
            Sanctum::actingAs($user);

            $this->getJson('/api/admin/staff')->assertForbidden();
            $this->postJson('/api/admin/staff', ['name' => 'X', 'email' => 'x@aiu.edu'])->assertForbidden();
            $this->getJson('/api/admin/students')->assertForbidden();
            $this->getJson('/api/admin/settings')->assertForbidden();
        }
    }

    public function test_students_list_filters_by_standing(): void
    {
        User::factory()->student()->create(['name' => 'Good Student']);
        User::factory()->student()->banned()->create(['name' => 'Banned Student']);
        $warned = User::factory()->student()->create(['name' => 'Warned Student']);
        $warned->strikes()->create(['reason' => 'Missed booking', 'expires_at' => now()->addDays(20)]);

        Sanctum::actingAs($this->admin);

        $this->getJson('/api/admin/students?standing=banned')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Banned Student');
        $this->getJson('/api/admin/students?standing=warned')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Warned Student');
        $this->getJson('/api/admin/students?search=Warned')->assertOk()->assertJsonCount(1, 'data');

        $this->getJson("/api/admin/students/{$warned->id}")
            ->assertOk()
            ->assertJsonPath('data.standing.counting_strikes', 1)
            ->assertJsonPath('data.standing.level', 'warning');
    }

    public function test_logout_all_revokes_every_token(): void
    {
        $user = User::factory()->student()->create();
        $first = $user->createToken('a')->plainTextToken;
        $user->createToken('b');

        $this->postJson('/api/logout-all', [], $this->bearer($first))
            ->assertOk()
            ->assertJsonPath('revoked_tokens', 2);

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_an_email_is_locked_after_five_failed_logins(): void
    {
        User::factory()->create(['email' => 'lock@aiu.edu', 'password' => 'Secret123']);

        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"]) // the lock follows the email, whatever the address
                ->postJson('/api/login', ['email' => 'lock@aiu.edu', 'password' => 'wrong-'.$i])
                ->assertStatus(422);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])
            ->postJson('/api/login', ['email' => 'lock@aiu.edu', 'password' => 'Secret123'])
            ->assertStatus(429)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_many_sign_ins_from_one_ip_address_are_not_blocked(): void
    {
        $users = User::factory()->count(12)->create(['password' => 'Secret123']);

        // A dormitory shares one address: everyone must be able to sign in
        foreach ($users as $user) {
            $this->postJson('/api/login', ['email' => $user->email, 'password' => 'Secret123'])->assertOk();
        }
    }

    public function test_registration_always_creates_a_student_and_asks_for_no_phone_number(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Ploy',
            'email' => 'ploy@example.com',
            'password' => 'secret123',
            'role' => 'admin',
        ])
            ->assertCreated()
            ->assertJsonPath('user.role', 'student')
            ->assertJsonPath('user.student_id', null)
            ->assertJsonPath('user.dorm_room', null)
            ->assertJsonPath('user.phone', null);

        $this->postJson('/api/register', [
            'name' => 'Weak',
            'email' => 'weak@example.com',
            'password' => 'onlyletters',
            'password_confirmation' => 'onlyletters',
        ])->assertStatus(422)->assertJsonValidationErrors(['password']);
    }
}
