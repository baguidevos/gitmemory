<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Projects\Models\Project;
use App\Domain\Repositories\Models\Repository;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Repository>
 */
class RepositoryFactory extends Factory
{
    protected $model = Repository::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $slug = $this->faker->unique()->slug(2);
        $path = '/projects/'.$slug;

        return [
            'project_id' => Project::factory(),
            'name' => $slug,
            'path' => $path,
            'normalized_path' => strtolower($path),
            'git_directory' => $path.'/.git',
            'default_branch' => 'main',
            'remote_url' => null,
            'last_scanned_at' => now(),
            'is_available' => true,
        ];
    }

    public function unavailable(): static
    {
        return $this->state(fn (): array => [
            'is_available' => false,
        ]);
    }
}
