<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Domain\Proposals\Enums\AiProposalStatus;
use App\Domain\Proposals\Enums\AiProposalType;
use App\Domain\Proposals\Enums\ProposalTargetType;
use App\Domain\Proposals\Models\AiProposal;
use App\Mcp\Support\McpToolExecutor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_proposals')]
#[Description('List AI proposals with optional filtering by status, proposal_type, target_type, or target_id.')]
#[IsReadOnly]
#[IsIdempotent]
final class ListProposalsTool extends Tool
{
    public function __construct(
        private readonly McpToolExecutor $executor,
    ) {}

    public function handle(Request $request): Response|ResponseFactory
    {
        return $this->executor->executeTool(
            request: $request,
            toolName: 'list_proposals',
            requiredAbility: 'read',
            operation: function () use ($request): ResponseFactory {
                $validated = $request->validate([
                    'status' => ['sometimes', 'string', Rule::enum(AiProposalStatus::class)],
                    'proposal_type' => ['sometimes', 'string', Rule::enum(AiProposalType::class)],
                    'target_type' => ['sometimes', 'string', Rule::enum(ProposalTargetType::class)],
                    'target_id' => ['sometimes', 'uuid'],
                    'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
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

                $limit = isset($validated['limit']) && is_numeric($validated['limit'])
                    ? (int) $validated['limit']
                    : 20;

                $proposals = $query->limit($limit)->get();

                return Response::structured([
                    'count' => $proposals->count(),
                    'proposals' => $proposals->map(static fn (AiProposal $proposal): array => [
                        'id' => $proposal->id,
                        'agent_connection_id' => $proposal->agent_connection_id,
                        'proposal_type' => $proposal->proposal_type->value,
                        'title' => $proposal->title,
                        'status' => $proposal->status->value,
                        'target_type' => $proposal->target_type->value,
                        'target_id' => $proposal->target_id,
                        'expected_version' => $proposal->expected_version,
                        'expires_at' => $proposal->expires_at?->toIso8601String(),
                        'reviewed_at' => $proposal->reviewed_at?->toIso8601String(),
                        'applied_at' => $proposal->applied_at?->toIso8601String(),
                        'created_at' => $proposal->created_at->toIso8601String(),
                    ])->values()->all(),
                ]);
            },
            subjectType: 'proposal',
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->enum(['pending', 'approved', 'rejected', 'applied', 'expired', 'superseded', 'failed']),
            'proposal_type' => $schema->string()->enum([
                'branch_memory_update',
                'task_create',
                'task_update',
                'note_create',
                'note_update',
                'session_summary_update',
                'technical_decision',
                'next_action',
            ]),
            'target_type' => $schema->string()->enum(['branch', 'task', 'note', 'session']),
            'target_id' => $schema->string()->description('Optional target entity UUID.'),
            'limit' => $schema->integer()->min(1)->max(50)->default(20),
        ];
    }
}
