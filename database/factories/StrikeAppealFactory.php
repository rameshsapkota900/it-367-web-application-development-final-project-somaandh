<?php

namespace Database\Factories;

use App\Models\Strike;
use App\Models\StrikeAppeal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StrikeAppeal>
 */
class StrikeAppealFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'strike_id' => Strike::factory(),
            'user_id' => fn (array $attributes) => Strike::find($attributes['strike_id'])->user_id,
            'message' => 'I was in the laundry room but my phone died, so I could not scan the QR code.',
            'status' => 'pending',
        ];
    }
}
