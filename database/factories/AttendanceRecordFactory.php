<?php

namespace Database\Factories;

use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttendanceRecord>
 */
class AttendanceRecordFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $clockIn = fake()->dateTimeBetween('-1 month', 'now');
        $hours = fake()->randomElement([2.0, 3.5, 4.0, 6.0]);
        $clockOut = (clone $clockIn)->modify("+{$hours} hours");

        return [
            'staff_id' => User::factory()->staff(),
            'clock_in' => $clockIn,
            'clock_out' => $clockOut,
            'duration_seconds' => $clockOut->getTimestamp() - $clockIn->getTimestamp(),
        ];
    }

    /**
     * State for an active shift currently in progress.
     */
    public function inProgress(): static
    {
        return $this->state(fn (array $attributes) => [
            'clock_out' => null,
            'duration_seconds' => null,
        ]);
    }
}
