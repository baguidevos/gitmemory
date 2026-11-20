<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Branches\Models\Branch;
use App\Domain\Proposals\Enums\AiProposalStatus;
use App\Domain\Proposals\Enums\AiProposalType;
use App\Domain\Proposals\Enums\ProposalTargetType;
use App\Domain\Proposals\Models\AiProposal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiProposal>
 */
class AiProposalFactory extends Factory
{
    protected $model = AiProposal::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'agent_connection_id' => null,
            'proposal_type' => AiProposalType::TaskCreate,
            'title' => $this->faker->sentence(4),
            'description' => $this->faker->optional()->sentence(),
            'status' => AiProposalStatus::Pending,
            'payload' => [
                'title' => $this->faker->sentence(3),
                'priority' => 'medium',
            ],
            'context' => null,
            'target_type' => ProposalTargetType::Branch,
            'target_id' => Branch::factory(),
            'expected_version' => null,
            'target_state_hash' => null,
            'expires_at' => CarbonImmutable::now()->addHours(72),
        ];
    }
}
