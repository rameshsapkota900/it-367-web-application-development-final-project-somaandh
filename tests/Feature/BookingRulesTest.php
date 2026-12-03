<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Machine;
use App\Models\OperatingHour;
use App\Models\SpecialClosure;
use App\Models\User;
use App\Support\AnalyticsCache;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Business rules BR1/BR2 edge cases, facility hours/closures, analytics cache
 * invalidation and privacy of the machine schedule.
 */
class BookingRulesTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private User $otherStudent;

    private User $staff;

    private Machine $machine;

    private string $date;

    protected function setUp(): void
    {
        parent::setUp();

        $this->student = User::factory()->student()->create();
        $this->otherStudent = User::factory()->student()->create();
        $this->staff = User::factory()->staff()->create();
        // 60-minute cycle: a booking starting at 10:00 ends at 11:00
        $this->machine = Machine::factory()->washer()->create(['status' => 'available', 'machine_number' => 'WM-01', 'cycle_minutes' => 60]);

        // Next Monday, so tests do not depend on today's weekday or time
        $this->date = now()->next(Carbon::MONDAY)->toDateString();
    }

    /**
     * The student sends only the start time; the server adds the machine's cycle.
     */
    private function book(string $start, ?string $date = null, ?Machine $machine = null)
    {
        return $this->postJson('/api/bookings', [
            'machine_id' => ($machine ?? $this->machine)->id,
            'booking_date' => $date ?? $this->date,
            'start_time' => $start,
        ]);
    }

    private function existingBooking(string $start, string $end, string $status = 'confirmed'): Booking
    {
        return Booking::factory()->create([
            'student_id' => $this->otherStudent->id,
            'machine_id' => $this->machine->id,
            'booking_date' => $this->date,
            'start_time' => $start,
            'end_time' => $end,
            'status' => $status,
        ]);
    }

    public function test_br1_rejects_a_slot_that_overlaps_an_existing_booking(): void
    {
        $this->existingBooking('10:00:00', '11:00:00');
        Sanctum::actingAs($this->student);

        $this->book('10:30')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['start_time']);
    }

    public function test_br1_allows_back_to_back_slots(): void
    {
        $this->existingBooking('10:00:00', '11:00:00');
        Sanctum::actingAs($this->student);

        $this->book('11:00')->assertCreated();
    }

    public function test_a_cancelled_slot_can_be_booked_again(): void
    {
        $this->existingBooking('10:00:00', '11:00:00', 'cancelled');
        Sanctum::actingAs($this->student);

        $this->book('10:00')
            ->assertCreated()
            ->assertJsonPath('data.status', 'confirmed');
    }

    public function test_cannot_book_a_start_time_that_has_already_passed(): void
    {
        Sanctum::actingAs($this->student);

        $this->book('00:00', now()->toDateString())
            ->assertStatus(422)
            ->assertJsonValidationErrors(['start_time']);
    }

    public function test_cannot_book_outside_operating_hours(): void
    {
        OperatingHour::create(['day_of_week' => 'monday', 'opening_time' => '08:00:00', 'closing_time' => '21:00:00', 'is_closed' => false]);
        Sanctum::actingAs($this->student);

        $this->book('07:00')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['start_time']);

        $this->book('20:30')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['start_time']);

        $this->book('08:00')->assertCreated();
    }

    public function test_cannot_book_on_a_closed_day(): void
    {
        OperatingHour::create(['day_of_week' => 'monday', 'opening_time' => '08:00:00', 'closing_time' => '21:00:00', 'is_closed' => true]);
        Sanctum::actingAs($this->student);

        $this->book('10:00')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['booking_date']);
    }

    public function test_cannot_book_during_a_special_closure(): void
    {
        SpecialClosure::create([
            'closure_name' => 'Deep Sanitization',
            'start_day' => $this->date,
            'start_time' => '08:00:00',
            'end_day' => $this->date,
            'end_time' => '12:00:00',
            'is_recurring' => false,
        ]);
        Sanctum::actingAs($this->student);

        $this->book('11:00')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['booking_date']);

        // After the closure ends the slot is bookable
        $this->book('12:00')->assertCreated();
    }

    public function test_recurring_closure_blocks_the_same_dates_every_year(): void
    {
        $lastYear = Carbon::parse($this->date)->subYear()->toDateString();

        SpecialClosure::create([
            'closure_name' => 'Annual Holiday',
            'start_day' => $lastYear,
            'start_time' => '00:00:00',
            'end_day' => $lastYear,
            'end_time' => '23:59:59',
            'is_recurring' => true,
        ]);
        Sanctum::actingAs($this->student);

        $this->book('10:00')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['booking_date']);
    }

    public function test_creating_or_cancelling_a_booking_clears_the_analytics_cache(): void
    {
        Cache::put(AnalyticsCache::KEY, ['stale' => true], 300);
        Sanctum::actingAs($this->student);

        $bookingId = $this->book('10:00')->assertCreated()->json('data.id');
        $this->assertFalse(Cache::has(AnalyticsCache::KEY));

        Cache::put(AnalyticsCache::KEY, ['stale' => true], 300);
        $this->patchJson("/api/bookings/{$bookingId}/cancel", ['cancellation_reason' => 'Plans changed'])->assertOk();
        $this->assertFalse(Cache::has(AnalyticsCache::KEY));
    }

    public function test_end_time_is_start_plus_the_machines_cycle_time(): void
    {
        $washer = Machine::factory()->washer()->create(['machine_number' => 'WM-12', 'capacity_kg' => 12, 'cycle_minutes' => 30]);
        Sanctum::actingAs($this->student);

        // Any end_time sent by the client is ignored
        $this->postJson('/api/bookings', [
            'machine_id' => $washer->id,
            'booking_date' => $this->date,
            'start_time' => '09:00',
            'end_time' => '15:00',
        ])
            ->assertCreated()
            ->assertJsonPath('data.start_time', '09:00:00')
            ->assertJsonPath('data.end_time', '09:30:00');
    }

    public function test_last_start_time_is_closing_time_minus_the_cycle(): void
    {
        OperatingHour::create(['day_of_week' => 'monday', 'opening_time' => '08:00:00', 'closing_time' => '22:00:00', 'is_closed' => false]);
        $washer = Machine::factory()->washer()->create(['machine_number' => 'WM-30', 'cycle_minutes' => 30]);
        Sanctum::actingAs($this->student);

        // 22:00 would finish at 22:30, after closing
        $this->book('22:00', null, $washer)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['start_time'])
            ->assertJsonFragment(['The laundry closes at 22:00 on Monday. With a 30-minute cycle, the last start time for WM-30 is 21:30.']);

        // 21:45 would finish at 22:15
        $this->book('21:45', null, $washer)->assertStatus(422);

        // 21:30 finishes exactly at 22:00
        $this->book('21:30', null, $washer)
            ->assertCreated()
            ->assertJsonPath('data.end_time', '22:00:00');
    }

    public function test_sabbath_closes_friday_19_00_to_saturday_19_00(): void
    {
        OperatingHour::create(['day_of_week' => 'friday', 'opening_time' => '08:00:00', 'closing_time' => '19:00:00', 'is_closed' => false]);
        OperatingHour::create(['day_of_week' => 'saturday', 'opening_time' => '19:00:00', 'closing_time' => '22:00:00', 'is_closed' => false]);
        $washer = Machine::factory()->washer()->create(['cycle_minutes' => 30]);
        $friday = now()->next(Carbon::FRIDAY)->toDateString();
        $saturday = now()->next(Carbon::SATURDAY)->toDateString();
        Sanctum::actingAs($this->student);

        // Friday: last 30-minute cycle starts 18:30; 18:45 would run into the Sabbath
        $this->book('18:45', $friday, $washer)->assertStatus(422)->assertJsonValidationErrors(['start_time']);
        $this->book('18:30', $friday, $washer)->assertCreated()->assertJsonPath('data.end_time', '19:00:00');

        // Saturday: closed until 19:00
        $this->book('10:00', $saturday, $washer)
            ->assertStatus(422)
            ->assertJsonFragment(['The laundry opens at 19:00 on Saturday.']);
    }

    public function test_cycle_may_not_run_past_midnight(): void
    {
        $washer = Machine::factory()->washer()->create(['cycle_minutes' => 30]);
        Sanctum::actingAs($this->student);

        $this->book('23:45', null, $washer)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['start_time']);
    }

    public function test_machine_schedule_hides_student_identity_from_students(): void
    {
        $this->existingBooking('10:00:00', '11:00:00');
        Sanctum::actingAs($this->student);

        $response = $this->getJson("/api/machines/{$this->machine->id}/bookings?booking_date={$this->date}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.start_time', '10:00:00')
            ->assertJsonPath('data.0.is_mine', false);

        $this->assertArrayNotHasKey('student', $response->json('data.0'));
        $this->assertArrayNotHasKey('student_id', $response->json('data.0'));
    }

    public function test_machine_schedule_shows_student_to_staff(): void
    {
        $this->existingBooking('10:00:00', '11:00:00');
        Sanctum::actingAs($this->staff);

        $this->getJson("/api/machines/{$this->machine->id}/bookings?booking_date={$this->date}")
            ->assertOk()
            ->assertJsonPath('data.0.student.id', $this->otherStudent->id);
    }

    public function test_machine_search_is_case_insensitive(): void
    {
        Machine::factory()->dryer()->create(['machine_number' => 'DR-01']);
        Sanctum::actingAs($this->student);

        $this->getJson('/api/machines?search=wm-01')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.machine_number', 'WM-01');
    }

    public function test_staff_can_search_bookings_by_student_name_or_machine(): void
    {
        $this->otherStudent->update(['name' => 'Sarah Dorm Resident']);
        $this->existingBooking('10:00:00', '11:00:00');

        $dryer = Machine::factory()->dryer()->create(['machine_number' => 'DR-02']);
        Booking::factory()->create(['student_id' => $this->student->id, 'machine_id' => $dryer->id]);

        Sanctum::actingAs($this->staff);

        $this->getJson('/api/bookings?search=sarah')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.student_id', $this->otherStudent->id);

        $this->getJson('/api/bookings?search=dr-02')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.machine_id', $dryer->id);
    }

    public function test_operating_hours_are_listed_monday_to_sunday(): void
    {
        foreach (['sunday', 'wednesday', 'monday', 'saturday', 'tuesday', 'friday', 'thursday'] as $day) {
            OperatingHour::create(['day_of_week' => $day, 'opening_time' => '08:00:00', 'closing_time' => '21:00:00', 'is_closed' => false]);
        }

        $days = collect($this->getJson('/api/operating-hours')->assertOk()->json('data'))->pluck('day_of_week')->all();

        $this->assertSame(['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'], $days);
    }

    public function test_authenticated_api_is_rate_limited_to_120_requests_per_minute(): void
    {
        Sanctum::actingAs($this->student);

        for ($i = 0; $i < 120; $i++) {
            $this->getJson('/api/user')->assertOk();
        }

        $this->getJson('/api/user')->assertStatus(429);
    }
}
