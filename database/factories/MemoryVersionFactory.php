<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
use App\Domain\Memory\Enums\MemorySource;
use App\Domain\Memory\Models\MemoryVersion;
use App\Domain\Memory\ValueObjects\BranchMemoryContent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MemoryVersion>
 */
class MemoryVersionFactory extends Factory
{
    protected $model = MemoryVersion::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $content = new BranchMemoryContent(
            objective: $this->faker->sentence(),
            description: $this->faker->paragraph(),
            status: BranchStatus::InProgress,
            currentState: $this->faker->sentence(),
            completedWork: [$this->faker->sentence()],
            technicalDecisions: [$this->faker->sentence()],
            knownIssues: [],
            remainingWork: [$this->faker->sentence()],
            nextAction: $this->faker->sentence(),
        );

        return [
            'branch_id' => Branch::factory(),
            'version' => 1,
            'content' => $content->toArray(),
            'source' => MemorySource::Manual,
            'change_reason' => 'Initial memory',
            'created_by_agent' => null,
            'created_at' => now(),
        ];
    }
}
