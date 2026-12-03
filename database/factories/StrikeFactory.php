<?php

namespace Database\Factories;

use App\Models\Strike;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Strike>
 */
class StrikeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->student(),
            'booking_id' => null,
            'reason' => 'Missed booking (no check-in)',
            'issued_by' => null,
            'expires_at' => now()->addDays(30),
        ];
    }

    /**
     * A strike older than the rolling window.
     */
    public function expired(): static
    {
        return $this->state(fn () => ['expires_at' => now()->subDay()]);
    }
}
