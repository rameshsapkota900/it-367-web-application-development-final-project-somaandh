<?php

namespace App\Models;

use App\Services\SettingsService;
use Carbon\Carbon;
use Database\Factories\BookingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Booking extends Model
{
    /** @use HasFactory<BookingFactory> */
    use HasFactory;

    /**
     * Every status a booking can have.
     *  - confirmed            booked, waiting for the student
     *  - in_progress          checked in (QR or staff) or a walk-in
     *  - completed            the cycle has ended
     *  - cancelled            cancelled by the student or staff
     *  - cancelled_by_system  holiday, hours change, maintenance or ban (never a strike)
     *  - no_show              no check-in during the window (a strike)
     */
    public const STATUSES = ['confirmed', 'in_progress', 'completed', 'cancelled', 'cancelled_by_system', 'no_show'];

    /**
     * Statuses that occupy the machine's time slot.
     */
    public const ACTIVE_STATUSES = ['confirmed', 'in_progress'];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'student_id',
        'machine_id',
        'booking_date',
        'start_time',
        'end_time',
        'status',
        'cancellation_reason',
        'checked_in_at',
        'check_in_method',
        'checked_in_by',
        'no_show_at',
        'cancelled_by',
        'is_walk_in',
        'reminder_sent_at',
        'check_in_notified_at',
        'finished_notified_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'booking_date' => 'date',
            'checked_in_at' => 'datetime',
            'no_show_at' => 'datetime',
            'is_walk_in' => 'boolean',
            'reminder_sent_at' => 'datetime',
            'check_in_notified_at' => 'datetime',
            'finished_notified_at' => 'datetime',
        ];
    }

    /**
     * The student who made this booking.
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    /**
     * The machine reserved for this booking.
     */
    public function machine(): BelongsTo
    {
        // withTrashed: booking history keeps showing a machine that was later deleted (soft delete)
        return $this->belongsTo(Machine::class, 'machine_id')->withTrashed();
    }

    /**
     * The staff member who checked the student in (staff fallback).
     */
    public function checkedInBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_in_by');
    }

    /**
     * Check if booking is currently active.
     */
    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    /**
     * The booking's start as a full date-time.
     */
    public function startsAt(): Carbon
    {
        return Carbon::parse($this->booking_date->format('Y-m-d').' '.$this->start_time);
    }

    /**
     * The booking's end as a full date-time.
     */
    public function endsAt(): Carbon
    {
        return Carbon::parse($this->booking_date->format('Y-m-d').' '.$this->end_time);
    }

    /**
     * Check if booking can be cancelled (at least 30 minutes before slot start).
     */
    public function canBeCancelled(): bool
    {
        if ($this->status !== 'confirmed') {
            return false;
        }

        $cutoff = (int) app(SettingsService::class)->get('cancellation_cutoff_minutes');

        return now()->diffInMinutes($this->startsAt(), false) >= $cutoff;
    }
}
