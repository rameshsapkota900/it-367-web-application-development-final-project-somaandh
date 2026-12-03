<?php

namespace Database\Factories;

use App\Models\OperatingHour;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OperatingHour>
 */
class OperatingHourFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        static $days = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
        static $index = 0;

        $day = $days[$index % count($days)];
        $index++;

        return [
            'day_of_week' => $day,
            'opening_time' => '08:00:00',
            'closing_time' => '21:00:00',
            'is_closed' => false,
        ];
    }

    /**
     * State for a closed day.
     */
    public function closed(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_closed' => true,
        ]);
    }
}
