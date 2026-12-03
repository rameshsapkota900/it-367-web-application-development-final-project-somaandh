<?php

namespace Database\Factories;

use App\Models\Booking;
use App\Models\Machine;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Booking>
 */
class BookingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startHour = fake()->numberBetween(8, 20);
        $startTime = sprintf('%02d:00:00', $startHour);
        $endTime = sprintf('%02d:00:00', $startHour + 1);

        return [
            'student_id' => User::factory(),
            'machine_id' => Machine::factory(),
            'booking_date' => now()->addDays(fake()->numberBetween(0, 5))->toDateString(),
            'start_time' => $startTime,
            'end_time' => $endTime,
            'status' => 'confirmed',
            'cancellation_reason' => null,
        ];
    }

    /**
     * State for completed booking.
     */
    public function completed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'completed',
        ]);
    }

    /**
     * State for cancelled booking.
     */
    public function cancelled(string $reason = 'Schedule conflict'): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'cancelled',
            'cancellation_reason' => $reason,
        ]);
    }
}
