<?php

namespace Tests\Unit;

use App\Models\SpecialClosure;
use Carbon\Carbon;
use Tests\TestCase;

/**
 * Pure date maths of holidays and closures: no database needed.
 */
class SpecialClosureWindowTest extends TestCase
{
    private function closure(string $startDay, string $endDay, bool $recurring = false, string $from = '00:00:00', string $to = '23:59:59'): SpecialClosure
    {
        return new SpecialClosure([
            'closure_name' => 'Test closure',
            'start_day' => $startDay,
            'start_time' => $from,
            'end_day' => $endDay,
            'end_time' => $to,
            'is_recurring' => $recurring,
        ]);
    }

    public function test_a_one_off_closure_ignores_the_reference_date(): void
    {
        $closure = $this->closure('2026-04-13', '2026-04-15');

        [$start, $end] = $closure->window(Carbon::parse('2030-01-01'));

        $this->assertSame('2026-04-13 00:00:00', $start->toDateTimeString());
        $this->assertSame('2026-04-15 23:59:59', $end->toDateTimeString());
    }

    public function test_a_yearly_closure_moves_to_the_reference_year(): void
    {
        $closure = $this->closure('2025-04-13', '2025-04-15', recurring: true);

        [$start] = $closure->window(Carbon::parse('2027-02-01'));

        $this->assertSame('2027-04-13', $start->toDateString());
    }

    public function test_a_yearly_closure_that_has_passed_shows_next_years_date(): void
    {
        $closure = $this->closure('2026-04-13', '2026-04-15', recurring: true);

        [$start, $end] = $closure->window(Carbon::parse('2026-11-27'));

        $this->assertSame('2027-04-13', $start->toDateString());
        $this->assertSame('2027-04-15', $end->toDateString());
    }

    public function test_a_closure_over_new_year_is_still_running_on_1_january(): void
    {
        $closure = $this->closure('2025-12-30', '2026-01-02', recurring: true);

        [$start, $end] = $closure->window(Carbon::parse('2027-01-01 10:00'));

        $this->assertSame('2026-12-30', $start->toDateString());
        $this->assertSame('2027-01-02', $end->toDateString());
        $this->assertTrue($closure->overlaps(Carbon::parse('2027-01-01 10:00'), Carbon::parse('2027-01-01 10:30')));
    }

    public function test_a_closure_on_29_february_stays_in_february_in_other_years(): void
    {
        $closure = $this->closure('2024-02-29', '2024-02-29', recurring: true);

        [$start, $end] = $closure->window(Carbon::parse('2027-01-15'));

        $this->assertSame('2027-02-28', $start->toDateString());
        $this->assertSame('2027-02-28', $end->toDateString());
    }

    public function test_touching_windows_do_not_overlap(): void
    {
        $closure = $this->closure('2026-12-01', '2026-12-01', from: '13:00:00', to: '17:00:00');

        // Ends exactly when the closure starts, and starts exactly when it ends
        $this->assertFalse($closure->overlaps(Carbon::parse('2026-12-01 12:30'), Carbon::parse('2026-12-01 13:00')));
        $this->assertFalse($closure->overlaps(Carbon::parse('2026-12-01 17:00'), Carbon::parse('2026-12-01 17:30')));

        // One minute inside either edge
        $this->assertTrue($closure->overlaps(Carbon::parse('2026-12-01 12:45'), Carbon::parse('2026-12-01 13:15')));
        $this->assertTrue($closure->overlaps(Carbon::parse('2026-12-01 16:45'), Carbon::parse('2026-12-01 17:15')));
    }

    public function test_the_blocking_message_names_the_closure_and_the_reason(): void
    {
        $closure = $this->closure('2026-12-01', '2026-12-01', from: '13:00:00', to: '17:00:00');
        $closure->reason = 'Electrical work';

        $message = $closure->blockingMessage();

        $this->assertStringContainsString('Test closure', $message);
        $this->assertStringContainsString('1 Dec 2026 13:00', $message);
        $this->assertStringEndsWith(': Electrical work', $message);
    }
}
