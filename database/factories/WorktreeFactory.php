<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Branches\Models\Branch;
use App\Domain\Repositories\Models\Repository;
use App\Domain\Worktrees\Models\Worktree;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Worktree>
 */
class WorktreeFactory extends Factory
{
    protected $model = Worktree::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $path = '/worktrees/'.$this->faker->unique()->slug(2);

        return [
            'repository_id' => Repository::factory(),
            'path' => $path,
            'normalized_path' => strtolower($path),
            'branch_id' => Branch::factory(),
            'head_commit' => $this->faker->sha1(),
            'is_primary' => false,
            'last_scanned_at' => now(),
        ];
    }

    public function primary(): static
    {
        return $this->state(fn (): array => [
            'is_primary' => true,
        ]);
    }
}
