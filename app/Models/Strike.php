<?php

namespace App\Models;

use Database\Factories\StrikeFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A no-show strike. It counts towards a ban while it is not expired,
 * not waived and not already used for a ban (rolling window, e.g. 30 days).
 */
class Strike extends Model
{
    /** @use HasFactory<StrikeFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'booking_id',
        'reason',
        'issued_by',
        'expires_at',
        'reset_at',
        'waived_at',
        'waived_by',
        'waive_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'reset_at' => 'datetime',
            'waived_at' => 'datetime',
        ];
    }

    /**
     * Strikes that still count towards the ban threshold.
     *
     * @param  Builder<Strike>  $query
     */
    public function scopeCounting(Builder $query): void
    {
        $query->whereNull('waived_at')
            ->whereNull('reset_at')
            ->where('expires_at', '>', now());
    }

    public function isCounting(): bool
    {
        return $this->waived_at === null && $this->reset_at === null && $this->expires_at->isFuture();
    }

    /**
     * "active" (counts now), "waived", "used_for_ban" or "expired".
     */
    public function state(): string
    {
        return match (true) {
            $this->waived_at !== null => 'waived',
            $this->reset_at !== null => 'used_for_ban',
            $this->expires_at->isPast() => 'expired',
            default => 'active',
        };
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function appeal(): HasOne
    {
        return $this->hasOne(StrikeAppeal::class);
    }
}
