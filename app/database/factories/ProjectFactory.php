<?php

namespace Database\Factories;

use App\Enums\ProjectStatus;
use App\Models\Client;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'name' => 'Portal '.fake()->words(2, true),
            'code' => fake()->unique()->bothify('PRJ-####'),
            'status' => ProjectStatus::Draft,
            'contract_value' => 40_000_000,
            'start_date' => '2027-01-04',
            'end_date' => '2027-03-26',
        ];
    }
}
