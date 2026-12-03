<?php

namespace App\Models;

use Database\Factories\MachineIssueFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A problem reported on a machine (e.g. "drum not spinning").
 */
class MachineIssue extends Model
{
    /** @use HasFactory<MachineIssueFactory> */
    use HasFactory;

    public const SEVERITIES = ['low', 'medium', 'high', 'critical'];

    public const STATUSES = ['open', 'in_progress', 'resolved'];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'machine_id',
        'reported_by',
        'description',
        'severity',
        'status',
        'resolution_note',
        'resolved_by',
        'resolved_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'resolved_at' => 'datetime',
        ];
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class)->withTrashed();
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
