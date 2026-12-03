<?php

namespace Database\Factories;

use App\Models\Machine;
use App\Models\MachineIssue;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MachineIssue>
 */
class MachineIssueFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'machine_id' => Machine::factory(),
            'reported_by' => User::factory()->staff(),
            'description' => fake()->randomElement([
                'Drum is not spinning',
                'Door does not lock',
                'Water leaking from the bottom',
                'Dryer stays cold',
            ]),
            'severity' => fake()->randomElement(['low', 'medium', 'high']),
            'status' => 'open',
        ];
    }
}
