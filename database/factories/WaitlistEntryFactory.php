<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\WaitlistEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WaitlistEntry>
 */
class WaitlistEntryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->student(),
            'machine_type' => fake()->randomElement(['washer', 'dryer']),
            'booking_date' => now()->addDay()->toDateString(),
            'notified_at' => null,
        ];
    }
}
