<?php

namespace Tests\Unit;

use App\Models\Machine;
use App\Models\Strike;
use App\Models\User;
use App\Policies\MachinePolicy;
use App\Policies\StrikeAppealPolicy;
use App\Policies\StrikePolicy;
use App\Policies\UserPolicy;
use Tests\TestCase;

/**
 * Who may do what: the rules in the policies, checked without a database.
 */
class RolePoliciesTest extends TestCase
{
    private function user(string $role, int $id): User
    {
        $user = new User(['role' => $role]);
        $user->id = $id;

        return $user;
    }

    public function test_only_an_admin_manages_accounts(): void
    {
        $admin = $this->user('admin', 1);
        $staff = $this->user('staff', 2);
        $student = $this->user('student', 3);
        $policy = new UserPolicy;

        $this->assertTrue($policy->viewAny($admin));
        $this->assertTrue($policy->create($admin));
        $this->assertTrue($policy->update($admin, $staff));
        $this->assertTrue($policy->restore($admin, $staff));

        foreach ([$staff, $student] as $other) {
            $this->assertFalse($policy->viewAny($other));
            $this->assertFalse($policy->create($other));
            $this->assertFalse($policy->update($other, $student));
            $this->assertFalse($policy->delete($other, $student));
            $this->assertFalse($policy->restore($other, $student));
        }
    }

    public function test_an_admin_cannot_delete_themselves_and_everyone_may_see_their_own_profile(): void
    {
        $admin = $this->user('admin', 1);
        $student = $this->user('student', 3);
        $policy = new UserPolicy;

        $this->assertFalse($policy->delete($admin, $admin));
        $this->assertTrue($policy->delete($admin, $student));

        $this->assertTrue($policy->view($student, $student));
        $this->assertFalse($policy->view($student, $this->user('student', 4)));
        $this->assertTrue($policy->view($admin, $student));
    }

    public function test_only_students_can_be_disciplined_and_only_by_an_admin(): void
    {
        $policy = new UserPolicy;
        $admin = $this->user('admin', 1);

        $this->assertTrue($policy->discipline($admin, $this->user('student', 3)));
        $this->assertFalse($policy->discipline($admin, $this->user('staff', 2)));
        $this->assertFalse($policy->discipline($admin, $this->user('admin', 5)));
        $this->assertFalse($policy->discipline($this->user('staff', 2), $this->user('student', 3)));
    }

    public function test_machines_are_created_and_deleted_by_the_admin_but_updated_by_staff_too(): void
    {
        $policy = new MachinePolicy;
        $machine = new Machine;

        $this->assertTrue($policy->create($this->user('admin', 1)));
        $this->assertTrue($policy->delete($this->user('admin', 1), $machine));
        $this->assertFalse($policy->create($this->user('staff', 2)));
        $this->assertFalse($policy->delete($this->user('staff', 2), $machine));

        $this->assertTrue($policy->update($this->user('staff', 2), $machine));
        $this->assertFalse($policy->update($this->user('student', 3), $machine));

        // Everyone signed in may look at the machines
        $this->assertTrue($policy->viewAny($this->user('student', 3)));
        $this->assertTrue($policy->view($this->user('student', 3), $machine));
    }

    public function test_strikes_staff_waive_students_appeal_admin_decides(): void
    {
        $mine = new Strike;
        $mine->user_id = 3;
        $student = $this->user('student', 3);
        $staff = $this->user('staff', 2);
        $admin = $this->user('admin', 1);
        $strikes = new StrikePolicy;

        $this->assertTrue($strikes->waive($staff, $mine));
        $this->assertTrue($strikes->waive($admin, $mine));
        $this->assertFalse($strikes->waive($student, $mine));

        $this->assertTrue($strikes->appeal($student, $mine));
        $this->assertFalse($strikes->appeal($this->user('student', 4), $mine));
        $this->assertFalse($strikes->appeal($admin, $mine), 'Only the student can appeal their own strike');

        $this->assertTrue($strikes->view($student, $mine));
        $this->assertFalse($strikes->view($this->user('student', 4), $mine));

        $appeals = new StrikeAppealPolicy;
        $this->assertTrue($appeals->viewAny($admin));
        $this->assertFalse($appeals->viewAny($staff));
        $this->assertFalse($appeals->viewAny($student));
    }

    public function test_the_role_helpers_agree_with_each_other(): void
    {
        $admin = $this->user('admin', 1);
        $staff = $this->user('staff', 2);
        $student = $this->user('student', 3);

        $this->assertTrue($admin->isAdmin() && $admin->isStaffOrAdmin() && ! $admin->isStaff() && ! $admin->isStudent());
        $this->assertTrue($staff->isStaff() && $staff->isStaffOrAdmin() && ! $staff->isAdmin());
        $this->assertTrue($student->isStudent() && ! $student->isStaffOrAdmin());
    }
}
