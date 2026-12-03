<?php

namespace Tests\Feature;

use App\Models\Machine;
use App\Models\OperatingHour;
use App\Models\SpecialClosure;
use App\Models\User;
use App\Notifications\ScheduleAnnouncement;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * A holiday, a closure or new opening hours reach everyone's bell at once,
 * not only the students whose bookings they cancel.
 */
class ScheduleAnnouncementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $student;

    private User $otherStudent;

    private User $staff;

    private Carbon $monday;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->staff = User::factory()->staff()->create();
        $this->student = User::factory()->student()->create();
        $this->otherStudent = User::factory()->student()->create();
        Machine::factory()->washer()->create();
        $this->monday = now()->next(Carbon::MONDAY)->startOfDay();

        OperatingHour::create(['day_of_week' => 'monday', 'opening_time' => '08:00:00', 'closing_time' => '22:00:00', 'is_closed' => false]);
    }

    private function closurePayload(array $overrides = []): array
    {
        return array_merge([
            'closure_name' => 'Hari Raya',
            'reason' => 'Public holiday',
            'type' => 'holiday',
            'start_day' => $this->monday->toDateString(),
            'start_time' => '08:00',
            'end_day' => $this->monday->toDateString(),
            'end_time' => '22:00',
        ], $overrides);
    }

    public function test_a_new_holiday_is_announced_to_every_active_student_staff_member_and_admin_including_the_author(): void
    {
        Notification::fake();
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/special-closures', $this->closurePayload())->assertCreated();

        foreach ([$this->student, $this->otherStudent, $this->staff, $this->admin] as $user) {
            Notification::assertSentTo($user, ScheduleAnnouncement::class, function ($n) use ($user) {
                $data = $n->toArray($user);

                return $data['type'] === 'schedule_announcement'
                    && $data['title'] === 'Laundry closed: Hari Raya'
                    && str_contains($data['message'], 'Public holiday');
            });
        }
    }

    public function test_deactivated_accounts_are_not_notified(): void
    {
        Notification::fake();
        $this->otherStudent->update(['is_active' => false]);
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/special-closures', $this->closurePayload())->assertCreated();

        Notification::assertNotSentTo($this->otherStudent, ScheduleAnnouncement::class);
        Notification::assertSentTo($this->student, ScheduleAnnouncement::class);
    }

    public function test_editing_and_removing_a_closure_are_announced_too(): void
    {
        $closure = SpecialClosure::create($this->closurePayload() + ['created_by' => $this->admin->id]);
        Notification::fake();
        Sanctum::actingAs($this->admin);

        $this->putJson("/api/special-closures/{$closure->id}", $this->closurePayload(['end_time' => '18:00']))->assertOk();
        Notification::assertSentTo($this->student, ScheduleAnnouncement::class, fn ($n) => $n->toArray($this->student)['title'] === 'Closure changed: Hari Raya');

        $this->deleteJson("/api/special-closures/{$closure->id}")->assertSuccessful();
        Notification::assertSentTo($this->student, ScheduleAnnouncement::class, fn ($n) => $n->toArray($this->student)['title'] === 'Closure removed: Hari Raya');
    }

    public function test_new_opening_hours_are_announced(): void
    {
        Notification::fake();
        $hours = OperatingHour::where('day_of_week', 'monday')->first();
        Sanctum::actingAs($this->admin);

        $this->putJson("/api/operating-hours/{$hours->id}", ['opening_time' => '09:00', 'closing_time' => '20:00', 'is_closed' => false])->assertOk();

        Notification::assertSentTo($this->student, ScheduleAnnouncement::class, function ($n) {
            $data = $n->toArray($this->student);

            return $data['title'] === 'Opening hours changed: Monday' && str_contains($data['message'], '09:00 to 20:00');
        });
    }

    public function test_the_announcement_reaches_the_students_bell_through_the_api(): void
    {
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/special-closures', $this->closurePayload())->assertCreated();

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->student);

        $this->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('meta.unread_count', 1)
            ->assertJsonPath('data.0.type', 'schedule_announcement')
            ->assertJsonPath('data.0.title', 'Laundry closed: Hari Raya');
    }

    public function test_the_admin_who_removes_a_closure_sees_it_in_their_own_notifications_too(): void
    {
        $closure = SpecialClosure::create($this->closurePayload() + ['created_by' => $this->admin->id]);
        Sanctum::actingAs($this->admin);

        $this->deleteJson("/api/special-closures/{$closure->id}")->assertSuccessful();

        $this->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Closure removed: Hari Raya');
    }

    public function test_a_staff_member_who_adds_and_removes_a_holiday_sees_both_notices_and_so_do_the_admins(): void
    {
        Sanctum::actingAs($this->staff);
        $id = $this->postJson('/api/special-closures', $this->closurePayload())->assertCreated()->json('data.id');
        $this->deleteJson("/api/special-closures/{$id}")->assertSuccessful();

        $titles = collect($this->getJson('/api/notifications')->assertOk()->assertJsonPath('meta.unread_count', 2)->json('data'))->pluck('title')->sort()->values()->all();
        $this->assertSame(['Closure removed: Hari Raya', 'Laundry closed: Hari Raya'], $titles);

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/notifications')->assertOk()->assertJsonPath('meta.unread_count', 2);
    }
}
