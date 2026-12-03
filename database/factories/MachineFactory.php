<?php

namespace Database\Factories;

use App\Models\Machine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Machine>
 */
class MachineFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        static $number = 1;

        return [
            'machine_number' => 'M-'.str_pad((string) $number++, 2, '0', STR_PAD_LEFT),
            'machine_type' => fake()->randomElement(['washer', 'dryer']),
            'capacity_kg' => fake()->randomElement([8, 10, 12, 15]),
            'price' => fake()->randomElement([20.00, 30.00, 40.00]),
            'cycle_minutes' => fake()->randomElement([30, 40, 45, 60]),
            'status' => 'available',
        ];
    }

    /**
     * Set machine as a washer.
     */
    public function washer(): static
    {
        return $this->state(fn (array $attributes) => [
            'machine_type' => 'washer',
        ]);
    }

    /**
     * Set machine as a dryer.
     */
    public function dryer(): static
    {
        return $this->state(fn (array $attributes) => [
            'machine_type' => 'dryer',
        ]);
    }

    /**
     * Set machine as under maintenance.
     */
    public function maintenance(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'maintenance',
        ]);
    }

    /**
     * Set machine as in use.
     */
    public function inUse(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'in_use',
        ]);
    }
}
