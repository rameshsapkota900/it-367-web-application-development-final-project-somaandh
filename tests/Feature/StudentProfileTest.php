<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Students give their own student ID, room number and phone number on the Account page
 * (registration asks for none of them, and nothing is made up for them).
 */
class StudentProfileTest extends TestCase
{
    use RefreshDatabase;

    private function details(array $overrides = []): array
    {
        return $overrides + ['student_id' => '2026045', 'dorm_room' => 'B-204', 'phone' => '+66 81 234 5678'];
    }

    public function test_a_new_student_has_no_student_details_until_they_add_them(): void
    {
        $this->postJson('/api/register', ['name' => 'Mia', 'email' => 'mia@example.com', 'password' => 'Secret123'])
            ->assertCreated()
            ->assertJsonPath('user.student_id', null)
            ->assertJsonPath('user.dorm_room', null)
            ->assertJsonPath('user.phone', null);
    }

    public function test_a_student_saves_their_student_id_room_and_phone_number(): void
    {
        $student = User::factory()->student()->create();
        Sanctum::actingAs($student);

        $this->putJson('/api/user/profile', $this->details(['student_id' => '  2026045 ']))
            ->assertOk()
            ->assertJsonPath('data.student_id', '2026045')
            ->assertJsonPath('data.dorm_room', 'B-204')
            ->assertJsonPath('data.phone', '+66 81 234 5678');

        $this->getJson('/api/user')->assertJsonPath('data.student_id', '2026045')->assertJsonPath('data.phone', '+66 81 234 5678');
        $this->assertSame('2026045', $student->fresh()->student_id);
    }

    public function test_all_three_are_required_the_student_id_is_unique_and_the_phone_looks_like_a_phone(): void
    {
        User::factory()->student()->create()->forceFill(['student_id' => '2026001'])->save();
        $student = User::factory()->student()->create();
        Sanctum::actingAs($student);

        $this->putJson('/api/user/profile', [])->assertStatus(422)->assertJsonValidationErrors(['student_id', 'dorm_room', 'phone']);
        $this->putJson('/api/user/profile', $this->details(['student_id' => '2026001']))->assertStatus(422)->assertJsonValidationErrors(['student_id']);
        $this->putJson('/api/user/profile', $this->details(['phone' => 'call me']))->assertStatus(422)->assertJsonValidationErrors(['phone']);

        // Saving your own ID again is fine
        $this->putJson('/api/user/profile', $this->details(['student_id' => '2026002']))->assertOk();
        $this->putJson('/api/user/profile', $this->details(['student_id' => '2026002', 'dorm_room' => 'A-2']))->assertOk();
    }

    public function test_staff_and_admins_cannot_use_the_student_profile_and_guests_are_turned_away(): void
    {
        $this->putJson('/api/user/profile', $this->details())->assertUnauthorized();

        foreach ([User::factory()->staff()->create(), User::factory()->admin()->create()] as $user) {
            Sanctum::actingAs($user);
            $this->putJson('/api/user/profile', $this->details())->assertForbidden();
        }
    }

    public function test_the_profile_cannot_be_used_to_change_anything_else(): void
    {
        $student = User::factory()->student()->create();
        Sanctum::actingAs($student);

        $this->putJson('/api/user/profile', $this->details(['role' => 'admin', 'email' => 'x@y.z', 'is_active' => false]))->assertOk();

        $fresh = $student->fresh();
        $this->assertSame('student', $fresh->role);
        $this->assertSame($student->email, $fresh->email);
        $this->assertTrue((bool) $fresh->is_active);
    }

    public function test_the_admin_sees_a_students_details_in_the_student_list(): void
    {
        $student = User::factory()->student()->create();
        $student->forceFill(['student_id' => '2026050', 'dorm_room' => 'C-3', 'phone' => '0811111111'])->save();
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson("/api/admin/students/{$student->id}")
            ->assertOk()
            ->assertJsonPath('data.student_id', '2026050')
            ->assertJsonPath('data.dorm_room', 'C-3')
            ->assertJsonPath('data.phone', '0811111111');
    }
}
