<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Projects\Enums\ProjectStatus;
use App\Domain\Projects\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    protected $model = Project::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = $this->faker->unique()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.$this->faker->unique()->numberBetween(100, 9999),
            'description' => $this->faker->optional()->sentence(),
            'status' => ProjectStatus::Active,
            'color' => $this->faker->optional()->safeHexColor(),
        ];
    }

    public function paused(): static
    {
        return $this->state(fn (): array => [
            'status' => ProjectStatus::Paused,
        ]);
    }

    public function archived(): static
    {
        return $this->state(fn (): array => [
            'status' => ProjectStatus::Archived,
        ]);
    }
}
