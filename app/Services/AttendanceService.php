<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\OperatingHour;
use App\Notifications\ShiftAutoClosed;
use App\Support\SafeNotify;
use Carbon\Carbon;

/**
 * Staff and admins can only be on shift while the laundry is open.
 *
 *  - Clock-in works from opening time until closing time of that weekday
 *    (08:00–22:00 by default; Friday closes at 19:00 and Saturday opens at 19:00).
 *  - A shift that is still open at closing time is closed automatically at closing time.
 *  - With no opening hours configured nothing is restricted, but a shift is never
 *    kept open longer than MAX_UNRESTRICTED_SHIFT_HOURS.
 */
class AttendanceService
{
    /**
     * Longest shift when no opening hours are configured (a forgotten clock-out).
     */
    public const MAX_UNRESTRICTED_SHIFT_HOURS = 16;

    public function __construct(protected ScheduleService $schedule) {}

    /**
     * Why a clock-in is not allowed at this moment, or null when it is.
     */
    public function clockInProblem(Carbon $now): ?string
    {
        $hours = $this->schedule->hoursFor($now);

        if ($hours === null) {
            return null;
        }

        if ($hours->is_closed) {
            return 'The laundry is closed today, so you cannot clock in.';
        }

        [$opens, $closes] = $this->window($hours, $now);

        if ($now->lt($opens)) {
            return "You can clock in from {$opens->format('H:i')}, when the laundry opens.";
        }

        if ($now->gte($closes)) {
            return "The laundry closed at {$closes->format('H:i')}, so you can no longer clock in today.";
        }

        return null;
    }

    /**
     * The moment an open shift must end: closing time on the day it started
     * (null while the shift may continue, i.e. no hours configured and not too long).
     */
    public function mustEndBy(AttendanceRecord $shift, Carbon $now): ?Carbon
    {
        $hours = $this->schedule->hoursFor($shift->clock_in);

        if ($hours === null) {
            return $shift->clock_in->copy()->addHours(self::MAX_UNRESTRICTED_SHIFT_HOURS);
        }

        // The day was marked closed after the shift began: end it now
        if ($hours->is_closed) {
            return $now->copy();
        }

        return $this->window($hours, $shift->clock_in)[1];
    }

    /**
     * When a manual clock-out is recorded: now, but never later than closing time.
     */
    public function clockOutTime(AttendanceRecord $shift, Carbon $now): Carbon
    {
        $limit = $this->mustEndBy($shift, $now);

        return $limit !== null && $limit->lt($now) ? $limit : $now->copy();
    }

    /**
     * Close every shift that has reached closing time.
     *
     * @return int number of shifts closed
     */
    public function closeOverdueShifts(?Carbon $now = null): int
    {
        $now ??= now();
        $closed = 0;

        AttendanceRecord::query()
            ->whereNull('clock_out')
            ->with('staff')
            ->get()
            ->each(function (AttendanceRecord $shift) use ($now, &$closed) {
                $limit = $this->mustEndBy($shift, $now);

                if ($limit === null || $now->lt($limit)) {
                    return;
                }

                // Never before the clock-in itself (hours edited after the shift began)
                $clockOut = $limit->lt($shift->clock_in) ? $shift->clock_in->copy() : $limit;

                $shift->update([
                    'clock_out' => $clockOut,
                    'duration_seconds' => $shift->elapsedSecondsUntil($clockOut),
                    'auto_clocked_out' => true,
                ]);

                SafeNotify::send($shift->staff, new ShiftAutoClosed($shift));
                $closed++;
            });

        return $closed;
    }

    /**
     * Opening and closing as full date-times on the given day.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    protected function window(OperatingHour $hours, Carbon $day): array
    {
        return [
            $day->copy()->setTimeFromTimeString($hours->opening_time),
            $day->copy()->setTimeFromTimeString($hours->closing_time),
        ];
    }
}
