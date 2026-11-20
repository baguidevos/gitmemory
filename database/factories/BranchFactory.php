<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Branches\Enums\BranchPriority;
use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
use App\Domain\Repositories\Models\Repository;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    protected $model = Branch::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $seenAt = now();

        return [
            'repository_id' => Repository::factory(),
            'name' => 'feature/'.$this->faker->unique()->slug(2),
            'purpose' => $this->faker->optional()->sentence(),
            'description' => $this->faker->optional()->paragraph(),
            'status' => BranchStatus::Detected,
            'priority' => $this->faker->optional()->randomElement(BranchPriority::cases()),
            'first_seen_at' => $seenAt,
            'last_seen_at' => $seenAt,
            'last_activity_at' => $seenAt,
            'head_commit' => $this->faker->sha1(),
            'base_branch' => 'main',
            'is_remote' => false,
            'is_merged' => false,
            'merged_at' => null,
            'deleted_at' => null,
        ];
    }

    public function merged(): static
    {
        return $this->state(fn (): array => [
            'status' => BranchStatus::Merged,
            'is_merged' => true,
            'merged_at' => now(),
        ]);
    }

    public function deleted(): static
    {
        return $this->state(fn (): array => [
            'deleted_at' => now(),
        ]);
    }
}
