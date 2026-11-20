<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Events\Enums\GitEventType;
use App\Domain\Events\Models\GitEvent;
use App\Domain\Repositories\Models\Repository;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GitEvent>
 */
class GitEventFactory extends Factory
{
    protected $model = GitEvent::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $now = now();

        return [
            'repository_id' => Repository::factory(),
            'worktree_id' => null,
            'branch_id' => null,
            'event_type' => GitEventType::RepositoryChanged,
            'event_key' => 'evt-'.$this->faker->unique()->uuid(),
            'payload' => ['source' => 'test'],
            'occurred_at' => $now,
            'processed_at' => null,
            'created_at' => $now,
        ];
    }

    public function processed(): static
    {
        return $this->state(fn (): array => [
            'processed_at' => now(),
        ]);
    }
}
