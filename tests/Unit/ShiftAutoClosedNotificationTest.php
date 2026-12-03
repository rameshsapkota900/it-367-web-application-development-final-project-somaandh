<?php

namespace Tests\Unit;

use App\Models\AttendanceRecord;
use App\Notifications\ShiftAutoClosed;
use Carbon\Carbon;
use Tests\TestCase;

/**
 * The wording of the automatic clock-out notice: no database needed.
 */
class ShiftAutoClosedNotificationTest extends TestCase
{
    private function shift(string $in, string $out): AttendanceRecord
    {
        $clockIn = Carbon::parse($in);
        $clockOut = Carbon::parse($out);

        return new AttendanceRecord([
            'clock_in' => $clockIn,
            'clock_out' => $clockOut,
            'duration_seconds' => $clockOut->getTimestamp() - $clockIn->getTimestamp(),
            'auto_clocked_out' => true,
        ]);
    }

    public function test_the_message_names_the_closing_time_and_the_recorded_time(): void
    {
        $notice = new ShiftAutoClosed($this->shift('2026-12-07 14:00:00', '2026-12-07 22:00:00'));

        $this->assertSame('shift_auto_closed', $notice->type());
        $this->assertStringContainsString('22:00', $notice->message());
        $this->assertStringContainsString('8 hr 00 min', $notice->message());
    }

    public function test_minutes_are_shown_with_two_digits(): void
    {
        $notice = new ShiftAutoClosed($this->shift('2026-12-07 18:55:00', '2026-12-07 19:00:00'));

        $this->assertStringContainsString('0 hr 05 min', $notice->message());
    }

    public function test_it_is_an_in_app_notification_only(): void
    {
        $notice = new ShiftAutoClosed($this->shift('2026-12-07 20:00:00', '2026-12-07 22:00:00'));

        $this->assertSame(['database'], $notice->via(new \stdClass));
        $this->assertSame(7200, $notice->data()['duration_seconds']);
    }

    public function test_the_flag_is_a_boolean(): void
    {
        $this->assertTrue($this->shift('2026-12-07 20:00:00', '2026-12-07 22:00:00')->auto_clocked_out);
        $this->assertFalse((new AttendanceRecord(['auto_clocked_out' => 0]))->auto_clocked_out);
    }
}
