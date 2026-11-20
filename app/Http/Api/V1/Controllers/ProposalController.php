<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Controllers;

use App\Application\Proposals\Actions\ApplyAiProposal;
use App\Application\Proposals\Actions\ApproveAiProposal;
use App\Application\Proposals\Actions\CreateAiProposal;
use App\Application\Proposals\Actions\RejectAiProposal;
use App\Domain\Agents\Models\AgentConnection;
use App\Domain\Proposals\Enums\AiProposalStatus;
use App\Domain\Proposals\Enums\AiProposalType;
use App\Domain\Proposals\Enums\ProposalTargetType;
use App\Domain\Proposals\Models\AiProposal;
use App\Domain\Proposals\ValueObjects\ProposalActor;
use App\Http\Api\V1\Controllers\Concerns\ResolvesPagination;
use App\Http\Api\V1\Requests\RejectProposalRequest;
use App\Http\Api\V1\Requests\StoreProposalRequest;
use App\Http\Api\V1\Resources\AiProposalResource;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

final class ProposalController extends Controller
{
    use ResolvesPagination;

    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'status' => ['sometimes', 'string', Rule::enum(AiProposalStatus::class)],
            'proposal_type' => ['sometimes', 'string', Rule::enum(AiProposalType::class)],
            'target_type' => ['sometimes', 'string', Rule::enum(ProposalTargetType::class)],
            'target_id' => ['sometimes', 'uuid'],
            'agent_connection_id' => ['sometimes', 'uuid'],
        ]);

        $query = AiProposal::query()->orderByDesc('created_at');

        if (isset($validated['status']) && is_string($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (isset($validated['proposal_type']) && is_string($validated['proposal_type'])) {
            $query->where('proposal_type', $validated['proposal_type']);
        }

        if (isset($validated['target_type']) && is_string($validated['target_type'])) {
            $query->where('target_type', $validated['target_type']);
        }

        if (isset($validated['target_id']) && is_string($validated['target_id'])) {
            $query->where('target_id', $validated['target_id']);
        }

        if (isset($validated['agent_connection_id']) && is_string($validated['agent_connection_id'])) {
            $query->where('agent_connection_id', $validated['agent_connection_id']);
        }

        return AiProposalResource::collection($query->paginate($this->resolvePerPage($request)));
    }

    public function show(AiProposal $proposal): AiProposalResource
    {
        $proposal->load(['events' => static function ($query): void {
            $query->orderBy('created_at');
        }]);

        return new AiProposalResource($proposal);
    }

    public function store(StoreProposalRequest $request, CreateAiProposal $createAiProposal): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        $agentConnectionId = isset($validated['agent_connection_id']) && is_string($validated['agent_connection_id'])
            ? $validated['agent_connection_id']
            : null;

        if ($agentConnectionId !== null) {
            $connection = AgentConnection::query()->whereKey($agentConnectionId)->first();
            $actor = ProposalActor::agent(
                agentKey: $connection !== null ? $connection->agent_key : 'api-agent:'.$agentConnectionId,
                agentConnectionId: $agentConnectionId,
            );
        } else {
            $actor = ProposalActor::human($this->resolveHumanActorIdentifier($request));
        }

        /** @var array<string, mixed> $payload */
        $payload = is_array($validated['payload'] ?? null) ? $validated['payload'] : [];

        /** @var array<string, mixed>|null $context */
        $context = is_array($validated['context'] ?? null) ? $validated['context'] : null;

        $expiresAt = isset($validated['expires_at']) && is_string($validated['expires_at'])
            ? CarbonImmutable::parse($validated['expires_at'])
            : null;

        $proposal = $createAiProposal->execute(
            type: AiProposalType::from(is_string($validated['proposal_type'] ?? null) ? $validated['proposal_type'] : ''),
            title: is_string($validated['title'] ?? null) ? $validated['title'] : '',
            targetType: ProposalTargetType::from(is_string($validated['target_type'] ?? null) ? $validated['target_type'] : ''),
            targetId: is_string($validated['target_id'] ?? null) ? $validated['target_id'] : '',
            payload: $payload,
            actor: $actor,
            description: is_string($validated['description'] ?? null) ? $validated['description'] : null,
            context: $context,
            expectedVersion: is_numeric($validated['expected_version'] ?? null) ? (int) $validated['expected_version'] : null,
            expiresAt: $expiresAt,
        );

        return (new AiProposalResource($proposal))
            ->response()
            ->setStatusCode(201);
    }

    public function approve(Request $request, AiProposal $proposal, ApproveAiProposal $approveAiProposal): AiProposalResource
    {
        $approved = $approveAiProposal->execute(
            proposal: $proposal,
            actor: ProposalActor::human($this->resolveHumanActorIdentifier($request)),
        );

        return new AiProposalResource($approved);
    }

    public function reject(RejectProposalRequest $request, AiProposal $proposal, RejectAiProposal $rejectAiProposal): AiProposalResource
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        $rejected = $rejectAiProposal->execute(
            proposal: $proposal,
            actor: ProposalActor::human($this->resolveHumanActorIdentifier($request)),
            reason: is_string($validated['reason'] ?? null) ? $validated['reason'] : null,
        );

        return new AiProposalResource($rejected);
    }

    public function apply(Request $request, AiProposal $proposal, ApplyAiProposal $applyAiProposal): AiProposalResource
    {
        $applied = $applyAiProposal->execute(
            proposal: $proposal,
            actor: ProposalActor::human($this->resolveHumanActorIdentifier($request)),
        );

        return new AiProposalResource($applied);
    }

    private function resolveHumanActorIdentifier(Request $request): string
    {
        $user = $request->user();

        if ($user === null) {
            return 'api-human:anonymous';
        }

        $token = $user->currentAccessToken();
        $tokenKey = $token->getKey();

        return sprintf(
            'user:%s:token:%s',
            (string) $user->getAuthIdentifier(),
            is_scalar($tokenKey) ? (string) $tokenKey : 'session',
        );
    }
}
