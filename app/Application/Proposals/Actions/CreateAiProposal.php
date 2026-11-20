<?php

declare(strict_types=1);

namespace App\Application\Proposals\Actions;

use App\Application\Proposals\Services\ProposalPayloadValidator;
use App\Application\Proposals\Services\ProposalTargetInspector;
use App\Domain\Agents\Models\AgentConnection;
use App\Domain\Proposals\Enums\AiProposalStatus;
use App\Domain\Proposals\Enums\AiProposalType;
use App\Domain\Proposals\Enums\ProposalTargetType;
use App\Domain\Proposals\Exceptions\ProposalException;
use App\Domain\Proposals\Models\AiProposal;
use App\Domain\Proposals\Models\AiProposalEvent;
use App\Domain\Proposals\ValueObjects\ProposalActor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class CreateAiProposal
{
    public function __construct(
        private readonly ProposalPayloadValidator $payloadValidator,
        private readonly ProposalTargetInspector $targetInspector,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>|null  $context
     */
    public function execute(
        AiProposalType $type,
        string $title,
        ProposalTargetType $targetType,
        string $targetId,
        array $payload,
        ProposalActor $actor,
        ?string $description = null,
        ?array $context = null,
        ?int $expectedVersion = null,
        ?CarbonImmutable $expiresAt = null,
    ): AiProposal {
        $trimmedTitle = trim($title);

        if ($trimmedTitle === '') {
            throw ProposalException::payloadInvalid('Proposal title must not be empty.');
        }

        if ($actor->agentConnectionId !== null && ! AgentConnection::query()->whereKey($actor->agentConnectionId)->exists()) {
            throw ProposalException::unauthorized('The referenced agent connection does not exist.');
        }

        $validatedPayload = $this->payloadValidator->validate($type, $payload);
        $baseline = $this->targetInspector->captureTargetBaseline($type, $targetType, $targetId, $expectedVersion);

        $configuredTtl = config('git-memory.proposals.default_ttl_hours', 72);
        $defaultTtlHours = is_numeric($configuredTtl) ? max(1, (int) $configuredTtl) : 72;
        $resolvedExpiresAt = $expiresAt ?? CarbonImmutable::now()->addHours($defaultTtlHours);

        return DB::transaction(function () use (
            $type,
            $trimmedTitle,
            $description,
            $targetType,
            $targetId,
            $validatedPayload,
            $context,
            $baseline,
            $actor,
            $resolvedExpiresAt,
        ): AiProposal {
            $proposal = AiProposal::query()->create([
                'agent_connection_id' => $actor->agentConnectionId,
                'proposal_type' => $type,
                'title' => $trimmedTitle,
                'description' => $description !== null && trim($description) !== '' ? trim($description) : null,
                'status' => AiProposalStatus::Pending,
                'payload' => $validatedPayload,
                'context' => $context,
                'target_type' => $targetType,
                'target_id' => $targetId,
                'expected_version' => $baseline['expected_version'],
                'target_state_hash' => $baseline['state_hash'],
                'expires_at' => $resolvedExpiresAt,
            ]);

            AiProposalEvent::query()->create([
                'ai_proposal_id' => $proposal->id,
                'event_type' => 'created',
                'actor_type' => $actor->type,
                'actor_id' => $actor->identifier,
                'metadata' => [
                    'proposal_type' => $type->value,
                    'target_type' => $targetType->value,
                    'target_id' => $targetId,
                ],
                'created_at' => CarbonImmutable::now(),
            ]);

            return $proposal->load('events');
        });
    }
}
