<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Branches\Models\Branch;
use App\Domain\Sessions\Enums\SessionStatus;
use App\Domain\Sessions\Models\Session;
use App\Domain\Worktrees\Models\Worktree;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Session>
 */
class SessionFactory extends Factory
{
    protected $model = Session::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startedAt = CarbonImmutable::now();

        return [
            'worktree_id' => Worktree::factory(),
            'branch_id' => Branch::factory(),
            'status' => SessionStatus::Active,
            'objective' => $this->faker->optional()->sentence(),
            'summary' => null,
            'summary_details' => null,
            'next_action' => null,
            'started_at' => $startedAt,
            'last_activity_at' => $startedAt,
            'paused_at' => null,
            'ended_at' => null,
        ];
    }

    public function paused(): static
    {
        return $this->state(fn (): array => [
            'status' => SessionStatus::Paused,
            'paused_at' => CarbonImmutable::now(),
        ]);
    }

    public function completed(): static
    {
        return $this->state(fn (): array => [
            'status' => SessionStatus::Completed,
            'ended_at' => CarbonImmutable::now(),
        ]);
    }

    public function interrupted(): static
    {
        return $this->state(fn (): array => [
            'status' => SessionStatus::Interrupted,
            'ended_at' => CarbonImmutable::now(),
        ]);
    }
}
