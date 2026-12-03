<?php

namespace App\Models;

use Database\Factories\OperatingHourFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OperatingHour extends Model
{
    /** @use HasFactory<OperatingHourFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'day_of_week',
        'opening_time',
        'closing_time',
        'is_closed',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_closed' => 'boolean',
        ];
    }

    /**
     * Check if a given time falls within these operating hours.
     */
    public function isOpenAt(string $time): bool
    {
        if ($this->is_closed) {
            return false;
        }

        return $time >= $this->opening_time && $time <= $this->closing_time;
    }
}
