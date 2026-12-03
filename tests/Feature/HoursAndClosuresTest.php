<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Machine;
use App\Models\OperatingHour;
use App\Models\SpecialClosure;
use App\Models\User;
use App\Notifications\BookingCancelledBySystem;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Phase 1: opening hours, holidays/closures with a reason, system
 * cancellations, facility status and the 15-minute start-time list.
 */
class HoursAndClosuresTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private User $staff;

    private Machine $washer;

    private Carbon $monday;

    protected function setUp(): void
    {
        parent::setUp();

        $this->student = User::factory()->student()->create();
        $this->staff = User::factory()->staff()->create();
        $this->washer = Machine::factory()->washer()->create(['machine_number' => 'WM-01', 'cycle_minutes' => 30]);
        $this->monday = now()->next(Carbon::MONDAY)->startOfDay();

        OperatingHour::create(['day_of_week' => 'monday', 'opening_time' => '08:00:00', 'closing_time' => '22:00:00', 'is_closed' => false]);
    }

    private function closurePayload(array $overrides = []): array
    {
        return array_merge([
            'closure_name' => 'Electrical Maintenance',
            'reason' => 'Power cut in the dormitory',
            'type' => 'maintenance',
            'start_day' => $this->monday->toDateString(),
            'start_time' => '13:00',
            'end_day' => $this->monday->toDateString(),
            'end_time' => '17:00',
        ], $overrides);
    }

    public function test_booking_error_shows_closure_title_reason_and_times(): void
    {
        SpecialClosure::create($this->closurePayload() + ['created_by' => $this->staff->id]);
        Sanctum::actingAs($this->student);

        $response = $this->postJson('/api/bookings', [
            'machine_id' => $this->washer->id,
            'booking_date' => $this->monday->toDateString(),
            'start_time' => '14:00',
        ])->assertStatus(422)->assertJsonValidationErrors(['booking_date']);

        $message = $response->json('errors.booking_date.0');
        $this->assertStringContainsString('Electrical Maintenance', $message);
        $this->assertStringContainsString('Power cut in the dormitory', $message);
        $this->assertStringContainsString('13:00', $message);
        $this->assertStringContainsString('17:00', $message);
    }

    public function test_adding_a_closure_cancels_affected_bookings_without_a_strike(): void
    {
        Notification::fake();

        $inside = Booking::factory()->create([
            'student_id' => $this->student->id, 'machine_id' => $this->washer->id,
            'booking_date' => $this->monday->toDateString(), 'start_time' => '14:00:00', 'end_time' => '14:30:00',
        ]);
        $outside = Booking::factory()->create([
            'student_id' => $this->student->id, 'machine_id' => $this->washer->id,
            'booking_date' => $this->monday->toDateString(), 'start_time' => '09:00:00', 'end_time' => '09:30:00',
        ]);

        Sanctum::actingAs($this->staff);

        $this->postJson('/api/special-closures', $this->closurePayload())
            ->assertCreated()
            ->assertJsonPath('data.reason', 'Power cut in the dormitory')
            ->assertJsonPath('data.created_by', $this->staff->id)
            ->assertJsonPath('meta.cancelled_bookings', 1);

        $this->assertSame('cancelled_by_system', $inside->fresh()->status);
        $this->assertSame('confirmed', $outside->fresh()->status);
        $this->assertSame(0, $this->student->strikes()->count());
        Notification::assertSentTo($this->student, BookingCancelledBySystem::class, fn ($n) => str_contains($n->message(), 'Power cut'));
    }

    public function test_preview_shows_bookings_a_closure_would_cancel(): void
    {
        Booking::factory()->create([
            'student_id' => $this->student->id, 'machine_id' => $this->washer->id,
            'booking_date' => $this->monday->toDateString(), 'start_time' => '15:00:00', 'end_time' => '15:30:00',
        ]);

        Sanctum::actingAs($this->staff);

        $this->postJson('/api/special-closures/preview', $this->closurePayload())
            ->assertOk()
            ->assertJsonPath('data.count', 1)
            ->assertJsonPath('data.students.0.id', $this->student->id);

        $this->assertSame(0, SpecialClosure::count(), 'Preview must not save anything');
    }

    public function test_closure_can_be_edited_and_times_are_validated(): void
    {
        $closure = SpecialClosure::create($this->closurePayload() + ['created_by' => $this->staff->id]);
        Sanctum::actingAs($this->staff);

        $this->putJson("/api/special-closures/{$closure->id}", ['reason' => 'Rewiring finished early', 'end_time' => '15:00'])
            ->assertOk()
            ->assertJsonPath('data.reason', 'Rewiring finished early')
            ->assertJsonPath('data.end_time', '15:00:00');

        // Same day, ends before it starts
        $this->putJson("/api/special-closures/{$closure->id}", ['end_time' => '12:00'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['end_time']);

        // Already over
        $this->postJson('/api/special-closures', $this->closurePayload([
            'start_day' => now()->subDays(3)->toDateString(),
            'end_day' => now()->subDays(2)->toDateString(),
        ]))->assertStatus(422)->assertJsonValidationErrors(['end_day']);

        // Not a time
        $this->postJson('/api/special-closures', $this->closurePayload(['start_time' => 'noon']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['start_time']);
    }

    public function test_students_cannot_manage_closures_or_preview(): void
    {
        $closure = SpecialClosure::create($this->closurePayload());
        Sanctum::actingAs($this->student);

        $this->postJson('/api/special-closures/preview', $this->closurePayload())->assertForbidden();
        $this->putJson("/api/special-closures/{$closure->id}", ['reason' => 'x'])->assertForbidden();
        $this->getJson("/api/special-closures/{$closure->id}/affected-bookings")->assertForbidden();
    }

    public function test_changing_opening_hours_cancels_bookings_that_no_longer_fit(): void
    {
        Notification::fake();
        $hours = OperatingHour::where('day_of_week', 'monday')->first();

        $late = Booking::factory()->create([
            'student_id' => $this->student->id, 'machine_id' => $this->washer->id,
            'booking_date' => $this->monday->toDateString(), 'start_time' => '20:30:00', 'end_time' => '21:00:00',
        ]);

        Sanctum::actingAs($this->staff);

        $this->putJson("/api/operating-hours/{$hours->id}", ['opening_time' => '08:00', 'closing_time' => '20:00', 'is_closed' => false])
            ->assertOk()
            ->assertJsonPath('meta.cancelled_bookings', 1);

        $this->assertSame('cancelled_by_system', $late->fresh()->status);
        Notification::assertSentTo($this->student, BookingCancelledBySystem::class);

        $this->putJson("/api/operating-hours/{$hours->id}", ['opening_time' => '20:00', 'closing_time' => '08:00', 'is_closed' => false])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['closing_time']);
    }

    public function test_facility_status_reports_the_current_closure_with_reason(): void
    {
        $this->travelTo($this->monday->copy()->setTime(14, 0));

        SpecialClosure::create($this->closurePayload());

        $this->getJson('/api/facility/status')
            ->assertOk()
            ->assertJsonPath('data.is_open_now', false)
            ->assertJsonPath('data.hours.opens_at', '08:00')
            ->assertJsonPath('data.hours.closes_at', '22:00')
            ->assertJsonPath('data.current_closure.title', 'Electrical Maintenance')
            ->assertJsonPath('data.current_closure.reason', 'Power cut in the dormitory');

        $this->travelTo($this->monday->copy()->setTime(18, 0));

        $this->getJson('/api/facility/status')
            ->assertOk()
            ->assertJsonPath('data.is_open_now', true)
            ->assertJsonPath('data.current_closure', null);
    }

    public function test_available_slots_use_15_minute_steps_and_skip_taken_and_closed_times(): void
    {
        SpecialClosure::create($this->closurePayload());
        Booking::factory()->create([
            'student_id' => $this->student->id, 'machine_id' => $this->washer->id,
            'booking_date' => $this->monday->toDateString(), 'start_time' => '09:00:00', 'end_time' => '09:30:00',
        ]);

        Sanctum::actingAs($this->student);

        $data = $this->getJson("/api/bookings/available-slots?machine_id={$this->washer->id}&date={$this->monday->toDateString()}")
            ->assertOk()
            ->assertJsonPath('data.step_minutes', 15)
            ->assertJsonPath('data.cycle_minutes', 30)
            ->json('data.slots');

        $starts = array_column($data, 'start_time');

        $this->assertSame('08:00', $starts[0]);
        $this->assertContains('08:15', $starts);
        $this->assertContains('08:30', $starts);   // ends 09:00, back-to-back with the booking
        $this->assertNotContains('08:45', $starts); // would overlap 09:00–09:30
        $this->assertNotContains('09:00', $starts);
        $this->assertContains('09:30', $starts);
        $this->assertNotContains('13:00', $starts); // closure 13:00–17:00
        $this->assertNotContains('12:45', $starts); // would run into the closure
        $this->assertContains('17:00', $starts);
        $this->assertSame('21:30', end($starts));    // last start: 22:00 - 30 minutes
    }

    public function test_a_yearly_closure_shows_its_next_occurrence_once_this_years_has_passed(): void
    {
        $this->travelTo(Carbon::create(2026, 11, 27, 10, 0));

        SpecialClosure::create([
            'closure_name' => 'Songkran',
            'reason' => 'Thai New Year',
            'start_day' => '2026-04-13',
            'start_time' => '00:00:00',
            'end_day' => '2026-04-15',
            'end_time' => '23:59:59',
            'is_recurring' => true,
        ]);

        $this->getJson('/api/special-closures?upcoming=1')
            ->assertOk()
            ->assertJsonPath('data.0.label', '13 Apr 2027 00:00 – 15 Apr 2027 23:59');
    }

    public function test_a_yearly_closure_over_new_year_covers_the_first_of_january(): void
    {
        $closure = new SpecialClosure([
            'closure_name' => 'New Year break',
            'start_day' => '2025-12-30',
            'start_time' => '00:00:00',
            'end_day' => '2026-01-02',
            'end_time' => '23:59:59',
            'is_recurring' => true,
        ]);

        $janFirst = Carbon::create(2027, 1, 1, 10, 0);
        $this->assertTrue($closure->overlaps($janFirst, $janFirst->copy()->addMinutes(30)));

        $midYear = Carbon::create(2027, 6, 1, 10, 0);
        $this->assertFalse($closure->overlaps($midYear, $midYear->copy()->addMinutes(30)));
    }

    public function test_start_time_must_be_on_the_step_and_within_the_booking_window(): void
    {
        Sanctum::actingAs($this->student);

        $this->postJson('/api/bookings', [
            'machine_id' => $this->washer->id,
            'booking_date' => $this->monday->toDateString(),
            'start_time' => '09:07',
        ])->assertStatus(422)->assertJsonValidationErrors(['start_time']);

        $this->postJson('/api/bookings', [
            'machine_id' => $this->washer->id,
            'booking_date' => now()->addDays(8)->toDateString(),
            'start_time' => '09:00',
        ])->assertStatus(422)->assertJsonValidationErrors(['booking_date']);
    }
}
