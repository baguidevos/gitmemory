<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Branches\Models\Branch;
use App\Domain\Memory\Enums\MemorySource;
use App\Domain\Tasks\Enums\TaskPriority;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Tasks\Models\Task;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Task>
 */
class TaskFactory extends Factory
{
    protected $model = Task::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'title' => $this->faker->sentence(4),
            'description' => $this->faker->optional()->sentence(),
            'status' => TaskStatus::Pending,
            'priority' => $this->faker->optional()->randomElement(TaskPriority::cases()),
            'source' => MemorySource::Manual,
            'position' => 0,
            'completed_at' => null,
        ];
    }

    public function completed(): static
    {
        return $this->state(fn (): array => [
            'status' => TaskStatus::Completed,
            'completed_at' => now(),
        ]);
    }
}
