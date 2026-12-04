<?php

namespace Database\Factories;

use App\Enums\TaskPriority;
use App\Enums\TaskType;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Task>
 */
class TaskFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'board_column_id' => fn (array $attributes) => Project::query()->findOrFail($attributes['project_id'])->ensureBoardColumns()->first()->getKey(),
            'rank' => Task::rankFor(0),
            'title' => fake()->sentence(4),
            'type' => TaskType::Fitur,
            'priority' => TaskPriority::Sedang,
        ];
    }
}
