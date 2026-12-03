<?php

namespace App\Models;

use Carbon\Carbon;
use Database\Factories\SpecialClosureFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A holiday, maintenance day, event or emergency closure with a from–to window.
 */
class SpecialClosure extends Model
{
    /** @use HasFactory<SpecialClosureFactory> */
    use HasFactory;

    public const TYPES = ['holiday', 'maintenance', 'event', 'emergency'];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'closure_name',
        'reason',
        'type',
        'start_day',
        'start_time',
        'end_day',
        'end_time',
        'is_recurring',
        'created_by',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_recurring' => 'boolean',
        ];
    }

    /**
     * The staff member or admin who added the closure.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Check if a specific date overlaps with this special closure window.
     */
    public function covers(string $day): bool
    {
        return $day >= $this->start_day && $day <= $this->end_day;
    }

    /**
     * The closure window as [start, end] date-times. A recurring (yearly)
     * closure is moved to the occurrence that is in force at $reference, or
     * the next one if this year's has already ended.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function window(?Carbon $reference = null): array
    {
        $start = Carbon::parse($this->start_day.' '.$this->start_time);
        $end = Carbon::parse($this->end_day.' '.$this->end_time);

        if ($this->is_recurring && $reference !== null) {
            $yearShift = $reference->year - $start->year;
            // "NoOverflow": a closure on 29 Feb moves to 28 Feb in a non-leap year, not to 1 Mar
            $start = $start->addYearsNoOverflow($yearShift);
            $end = $end->addYearsNoOverflow($yearShift);

            if ($end->copy()->subYearNoOverflow()->gte($reference)) {
                // Last year's occurrence is still running (e.g. 30 Dec – 2 Jan seen on 1 Jan)
                $start = $start->subYearNoOverflow();
                $end = $end->subYearNoOverflow();
            } elseif ($end->lt($reference)) {
                // This year's occurrence is over: use next year's
                $start = $start->addYearNoOverflow();
                $end = $end->addYearNoOverflow();
            }
        }

        return [$start, $end];
    }

    /**
     * Check if a time window [$from, $to) overlaps this closure.
     */
    public function overlaps(Carbon $from, Carbon $to): bool
    {
        [$start, $end] = $this->window($from);

        return $from->lt($end) && $to->gt($start);
    }

    /**
     * Human-readable window, e.g. "13 Apr 2026 00:00 – 15 Apr 2026 23:59".
     */
    public function windowLabel(?Carbon $reference = null): string
    {
        [$start, $end] = $this->window($reference);

        return $start->format('j M Y H:i').' – '.$end->format('j M Y H:i');
    }

    /**
     * The message students see when this closure blocks a booking.
     */
    public function blockingMessage(?Carbon $reference = null): string
    {
        $message = "The laundry room is closed for {$this->closure_name} ({$this->windowLabel($reference)})";

        return $this->reason ? "{$message}: {$this->reason}" : "{$message}.";
    }
}
