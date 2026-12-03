<?php

namespace App\Notifications;

use App\Models\AttendanceRecord;

/**
 * Tells a staff member or admin that the system ended their shift at closing time.
 */
class ShiftAutoClosed extends LaundryNotification
{
    public function __construct(public AttendanceRecord $shift) {}

    public function type(): string
    {
        return 'shift_auto_closed';
    }

    public function title(): string
    {
        return 'You were clocked out automatically';
    }

    public function message(): string
    {
        $minutes = intdiv((int) $this->shift->duration_seconds, 60);
        $recorded = sprintf('%d hr %02d min', intdiv($minutes, 60), $minutes % 60);

        return "Your shift ended automatically at {$this->shift->clock_out->format('H:i')} because the laundry closed. {$recorded} was recorded. Clock out yourself next time to end it earlier.";
    }

    /**
     * @return array<string, mixed>
     */
    public function data(): array
    {
        return [
            'attendance_id' => $this->shift->id,
            'clock_out' => $this->shift->clock_out?->toIso8601String(),
            'duration_seconds' => $this->shift->duration_seconds,
        ];
    }
}
