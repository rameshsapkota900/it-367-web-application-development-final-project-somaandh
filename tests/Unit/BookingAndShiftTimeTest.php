<?php

namespace Tests\Unit;

use App\Models\AttendanceRecord;
use App\Models\Booking;
use Carbon\Carbon;
use Tests\TestCase;

/**
 * Small time calculations on the models: no database needed.
 */
class BookingAndShiftTimeTest extends TestCase
{
    private function booking(string $status = 'confirmed'): Booking
    {
        return new Booking([
            'booking_date' => '2026-12-07',
            'start_time' => '09:00:00',
            'end_time' => '09:30:00',
            'status' => $status,
        ]);
    }

    public function test_a_booking_knows_its_start_and_end(): void
    {
        $booking = $this->booking();

        $this->assertSame('2026-12-07 09:00:00', $booking->startsAt()->toDateTimeString());
        $this->assertSame('2026-12-07 09:30:00', $booking->endsAt()->toDateTimeString());
        $this->assertEquals(30, $booking->startsAt()->diffInMinutes($booking->endsAt()));
    }

    public function test_only_confirmed_and_in_progress_bookings_hold_a_slot(): void
    {
        foreach (['confirmed', 'in_progress'] as $status) {
            $this->assertTrue($this->booking($status)->isActive(), $status);
        }

        foreach (['completed', 'cancelled', 'cancelled_by_system', 'no_show'] as $status) {
            $this->assertFalse($this->booking($status)->isActive(), $status);
        }
    }

    public function test_shift_length_is_counted_in_whole_seconds(): void
    {
        $shift = new AttendanceRecord(['clock_in' => Carbon::parse('2026-12-01 08:00:00')]);

        $this->assertSame(3661, $shift->elapsedSecondsUntil(Carbon::parse('2026-12-01 09:01:01')));
    }

    public function test_a_shift_across_midnight_is_counted_correctly(): void
    {
        $shift = new AttendanceRecord(['clock_in' => Carbon::parse('2026-12-01 23:30:00')]);

        $this->assertSame(3600, $shift->elapsedSecondsUntil(Carbon::parse('2026-12-02 00:30:00')));
    }

    public function test_a_clock_out_before_the_clock_in_never_gives_negative_time(): void
    {
        $shift = new AttendanceRecord(['clock_in' => Carbon::parse('2026-12-01 09:00:00')]);

        $this->assertSame(0, $shift->elapsedSecondsUntil(Carbon::parse('2026-12-01 08:59:00')));
    }

    public function test_hours_are_derived_from_seconds_and_rounded_to_two_decimals(): void
    {
        $shift = new AttendanceRecord(['duration_seconds' => 3661]);
        $this->assertSame(1.02, $shift->calculatedTotalHours());

        $open = new AttendanceRecord(['clock_in' => Carbon::parse('2026-12-01 09:00:00')]);
        $this->assertTrue($open->isOpen());
        $this->assertNull($open->calculatedTotalHours());
    }
}
