<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Machine;
use App\Models\MachineIssue;
use App\Models\SpecialClosure;
use App\Models\Strike;
use App\Models\StrikeAppeal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Every list of records shows the latest one first (the latest booking, strike, appeal, issue ...).
 */
class LatestFirstListsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $student;

    private Machine $washer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->student = User::factory()->student()->create();
        $this->washer = Machine::factory()->washer()->create();
    }

    /** Make the third row the newest, however fast the test runs */
    private function stamp(string $model, array $ids): void
    {
        foreach ($ids as $minutesAgo => $id) {
            $model::whereKey($id)->update(['created_at' => now()->subMinutes(30 - $minutesAgo * 10)]);
        }
    }

    public function test_the_latest_booking_comes_first_even_when_it_is_for_an_earlier_day(): void
    {
        $day = now()->addDays(3)->toDateString();
        $first = Booking::factory()->create(['student_id' => $this->student->id, 'machine_id' => $this->washer->id, 'booking_date' => $day, 'start_time' => '09:00:00', 'end_time' => '09:30:00']);
        $second = Booking::factory()->create(['student_id' => $this->student->id, 'machine_id' => $this->washer->id, 'booking_date' => $day, 'start_time' => '11:00:00', 'end_time' => '11:30:00']);
        $latest = Booking::factory()->create(['student_id' => $this->student->id, 'machine_id' => $this->washer->id, 'booking_date' => now()->addDay()->toDateString(), 'start_time' => '08:00:00', 'end_time' => '08:30:00']);
        $this->stamp(Booking::class, [$first->id, $second->id, $latest->id]);

        Sanctum::actingAs($this->student);
        $this->getJson('/api/bookings')->assertOk()->assertJsonPath('data.0.id', $latest->id)->assertJsonPath('data.2.id', $first->id);

        Sanctum::actingAs($this->admin);
        $this->getJson('/api/bookings')->assertOk()->assertJsonPath('data.0.id', $latest->id);

        // A chosen sort still wins
        $this->getJson('/api/bookings?sort=booking_date')->assertOk()->assertJsonPath('data.0.id', $latest->id);
        $this->getJson('/api/bookings?sort=-booking_date')->assertOk()->assertJsonPath('data.0.id', $second->id)->assertJsonPath('data.2.id', $latest->id);
    }

    public function test_bookings_made_in_the_same_second_keep_a_fixed_order_with_the_newest_id_first(): void
    {
        $same = now()->startOfSecond();
        $ids = [];
        foreach (['09:00', '10:00', '11:00'] as $time) {
            $ids[] = Booking::factory()->create([
                'student_id' => $this->student->id, 'machine_id' => $this->washer->id, 'booking_date' => now()->addDay()->toDateString(),
                'start_time' => "{$time}:00", 'end_time' => "{$time}:30", 'created_at' => $same,
            ])->id;
        }

        Sanctum::actingAs($this->student);
        $this->assertSame(array_reverse($ids), collect($this->getJson('/api/bookings')->json('data'))->pluck('id')->all());
    }

    public function test_the_newest_accounts_come_first(): void
    {
        $old = User::factory()->student()->create(['name' => 'Aaron Old']);
        $new = User::factory()->student()->create(['name' => 'Zed New']);
        $this->stamp(User::class, [$old->id, $new->id]);
        User::whereKey($this->student->id)->update(['created_at' => now()->subDays(5)]);

        Sanctum::actingAs($this->admin);
        $names = collect($this->getJson('/api/admin/students')->assertOk()->json('data'))->pluck('name')->all();

        $this->assertSame('Zed New', $names[0]);
        $this->assertSame($this->student->name, end($names));
    }

    public function test_the_latest_strike_appeal_and_issue_come_first(): void
    {
        $strikes = Strike::factory()->count(3)->create(['user_id' => $this->student->id]);
        $this->stamp(Strike::class, $strikes->pluck('id')->all());
        $appeals = $strikes->map(fn ($strike) => StrikeAppeal::factory()->create(['strike_id' => $strike->id, 'user_id' => $this->student->id]));
        $this->stamp(StrikeAppeal::class, $appeals->pluck('id')->all());
        $issues = collect(range(1, 3))->map(fn () => MachineIssue::factory()->create(['machine_id' => $this->washer->id, 'reported_by' => $this->admin->id]));
        $this->stamp(MachineIssue::class, $issues->pluck('id')->all());

        Sanctum::actingAs($this->admin);
        $this->getJson('/api/strikes')->assertOk()->assertJsonPath('data.0.id', $strikes->last()->id)->assertJsonPath('data.2.id', $strikes->first()->id);
        $this->getJson('/api/appeals')->assertOk()->assertJsonPath('data.0.id', $appeals->last()->id);
        $this->getJson('/api/machine-issues')->assertOk()->assertJsonPath('data.0.id', $issues->last()->id);
    }

    public function test_the_closure_list_shows_the_latest_added_first_but_the_upcoming_list_runs_by_date(): void
    {
        $later = SpecialClosure::factory()->create(['closure_name' => 'Added first, later date', 'start_day' => now()->addDays(20)->toDateString(), 'end_day' => now()->addDays(21)->toDateString(), 'is_recurring' => false, 'created_by' => $this->admin->id]);
        $sooner = SpecialClosure::factory()->create(['closure_name' => 'Added last, sooner date', 'start_day' => now()->addDays(5)->toDateString(), 'end_day' => now()->addDays(6)->toDateString(), 'is_recurring' => false, 'created_by' => $this->admin->id]);
        $this->stamp(SpecialClosure::class, [$later->id, $sooner->id]);

        Sanctum::actingAs($this->admin);
        $this->getJson('/api/special-closures')->assertOk()->assertJsonPath('data.0.id', $sooner->id);

        $names = collect($this->getJson('/api/special-closures?upcoming=1')->json('data'))->pluck('id')->all();
        $this->assertSame([$sooner->id, $later->id], $names, 'Upcoming closures keep running by date');
    }
}
