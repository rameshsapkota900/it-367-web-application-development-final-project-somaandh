<?php

namespace Database\Factories;

use App\Models\SpecialClosure;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SpecialClosure>
 */
class SpecialClosureFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startDate = fake()->dateTimeBetween('now', '+2 months')->format('Y-m-d');
        $endDate = (clone Carbon::parse($startDate))->addDays(fake()->numberBetween(1, 3))->format('Y-m-d');

        return [
            'closure_name' => fake()->randomElement([
                'Songkran Campus Holiday',
                'National Holiday Maintenance',
                'Mid-Term Deep Sanitize',
                'Facility Electrical Upgrade',
            ]),
            'reason' => fake()->randomElement([
                'University holiday - staff on leave',
                'Scheduled cleaning of all machines',
                'Electrical maintenance in the dormitory',
            ]),
            'type' => fake()->randomElement(['holiday', 'maintenance', 'event']),
            'start_day' => $startDate,
            'start_time' => '00:00:00',
            'end_day' => $endDate,
            'end_time' => '23:59:59',
            'is_recurring' => false,
        ];
    }

    /**
     * Recurring annual closure state.
     */
    public function recurring(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_recurring' => true,
        ]);
    }
}
