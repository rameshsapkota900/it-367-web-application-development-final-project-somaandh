<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\AttendanceRecordFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceRecord extends Model
{
    /** @use HasFactory<AttendanceRecordFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'staff_id',
        'clock_in',
        'clock_out',
        'duration_seconds',
        'auto_clocked_out',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'clock_in' => 'datetime',
            'clock_out' => 'datetime',
            'duration_seconds' => 'integer',
            'auto_clocked_out' => 'boolean',
        ];
    }

    /**
     * Staff member who clocked this shift.
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }

    /**
     * Check if this shift is currently open (clocked in but not clocked out).
     */
    public function isOpen(): bool
    {
        return $this->clock_out === null;
    }

    public function elapsedSecondsUntil(CarbonInterface $endTime): int
    {
        return max(0, $endTime->getTimestamp() - $this->clock_in->getTimestamp());
    }

    public function calculatedTotalHours(): ?float
    {
        return $this->duration_seconds === null
            ? null
            : round($this->duration_seconds / 3600, 2);
    }
}
