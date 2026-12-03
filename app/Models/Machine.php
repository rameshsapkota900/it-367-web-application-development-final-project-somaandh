<?php

namespace App\Models;

use Database\Factories\MachineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Machine extends Model
{
    /** @use HasFactory<MachineFactory> */
    use HasFactory, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'machine_number',
        'machine_type',
        'capacity_kg',
        'price',
        'cycle_minutes',
        'status',
    ];

    public const STATUSES = ['available', 'in_use', 'maintenance', 'out_of_service'];

    /**
     * The QR secret is never serialised by default; MachineResource shows it to admins only.
     *
     * @var list<string>
     */
    protected $hidden = [
        'qr_token',
    ];

    /**
     * Every new machine gets its own QR check-in secret.
     */
    /**
     * A new machine is available unless the admin says otherwise (also in the API response
     * of the create call, not only in the database).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'available',
    ];

    protected static function booted(): void
    {
        static::creating(function (Machine $machine) {
            $machine->qr_token ??= Str::random(32);
        });
    }

    /**
     * Replace the QR secret (the old printed code stops working).
     */
    public function regenerateQrToken(): string
    {
        $this->qr_token = Str::random(32);
        $this->save();

        return $this->qr_token;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'capacity_kg' => 'integer',
            'price' => 'decimal:2',
            'cycle_minutes' => 'integer',
        ];
    }

    /**
     * Check if machine is available for booking.
     */
    public function isAvailable(): bool
    {
        return $this->status === 'available';
    }

    /**
     * Check if machine is currently under maintenance.
     */
    public function isUnderMaintenance(): bool
    {
        return $this->status === 'maintenance';
    }

    /**
     * Maintenance or retired machines cannot be booked.
     */
    public function isBookable(): bool
    {
        return ! in_array($this->status, ['maintenance', 'out_of_service'], true);
    }

    public function issues(): HasMany
    {
        return $this->hasMany(MachineIssue::class);
    }

    /**
     * All bookings scheduled on this machine.
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
