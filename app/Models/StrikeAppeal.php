<?php

namespace App\Models;

use Database\Factories\StrikeAppealFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A student's appeal against one strike (one appeal per strike, within 48 hours).
 */
class StrikeAppeal extends Model
{
    /** @use HasFactory<StrikeAppealFactory> */
    use HasFactory;

    public const STATUSES = ['pending', 'approved', 'rejected'];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'strike_id',
        'user_id',
        'message',
        'status',
        'review_note',
        'reviewed_by',
        'reviewed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
        ];
    }

    public function strike(): BelongsTo
    {
        return $this->belongsTo(Strike::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
