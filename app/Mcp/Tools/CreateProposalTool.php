<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Application\Proposals\Actions\CreateAiProposal;
use App\Domain\Proposals\Enums\AiProposalType;
use App\Domain\Proposals\Enums\ProposalTargetType;
use App\Domain\Proposals\ValueObjects\ProposalActor;
use App\Mcp\Support\McpExecutionContext;
use App\Mcp\Support\McpToolExecutor;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('create_proposal')]
#[Description('Submit a structured AI proposal for human review. Never modifies business data directly; an authorized human must approve and apply the proposal.')]
final class CreateProposalTool extends Tool
{
    public function __construct(
        private readonly McpToolExecutor $executor,
        private readonly CreateAiProposal $createAiProposal,
    ) {}

    public function handle(Request $request): Response|ResponseFactory
    {
        $targetType = $request->get('target_type');
        $targetId = $request->get('target_id');

        return $this->executor->executeTool(
            request: $request,
            toolName: 'create_proposal',
            requiredAbility: 'write',
            operation: function (McpExecutionContext $context) use ($request): ResponseFactory {
                $validated = $request->validate([
                    'proposal_type' => ['required', 'string', Rule::enum(AiProposalType::class)],
                    'title' => ['required', 'string', 'max:255'],
                    'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
                    'target_type' => ['required', 'string', Rule::enum(ProposalTargetType::class)],
                    'target_id' => ['required', 'uuid'],
                    'payload' => ['required', 'array'],
                    'context' => ['sometimes', 'nullable', 'array'],
                    'expected_version' => ['sometimes', 'nullable', 'integer', 'min:0'],
                    'expires_at' => ['sometimes', 'nullable', 'date', 'after:now'],
                ]);

                /** @var array<string, mixed> $payload */
                $payload = is_array($validated['payload']) ? $validated['payload'] : [];

                /** @var array<string, mixed>|null $proposalContext */
                $proposalContext = isset($validated['context']) && is_array($validated['context'])
                    ? $validated['context']
                    : null;

                $expiresAt = isset($validated['expires_at']) && is_string($validated['expires_at'])
                    ? CarbonImmutable::parse($validated['expires_at'])
                    : null;

                $proposal = $this->createAiProposal->execute(
                    type: AiProposalType::from(is_string($validated['proposal_type']) ? $validated['proposal_type'] : ''),
                    title: is_string($validated['title']) ? $validated['title'] : '',
                    targetType: ProposalTargetType::from(is_string($validated['target_type']) ? $validated['target_type'] : ''),
                    targetId: is_string($validated['target_id']) ? $validated['target_id'] : '',
                    payload: $payload,
                    actor: ProposalActor::agent(
                        agentKey: $context->connection->agent_key,
                        agentConnectionId: $context->connection->id,
                    ),
                    description: isset($validated['description']) && is_string($validated['description']) ? $validated['description'] : null,
                    context: $proposalContext,
                    expectedVersion: isset($validated['expected_version']) && is_numeric($validated['expected_version']) ? (int) $validated['expected_version'] : null,
                    expiresAt: $expiresAt,
                );

                return Response::structured([
                    'id' => $proposal->id,
                    'agent_connection_id' => $proposal->agent_connection_id,
                    'proposal_type' => $proposal->proposal_type->value,
                    'title' => $proposal->title,
                    'status' => $proposal->status->value,
                    'target_type' => $proposal->target_type->value,
                    'target_id' => $proposal->target_id,
                    'expected_version' => $proposal->expected_version,
                    'expires_at' => $proposal->expires_at?->toIso8601String(),
                    'created_at' => $proposal->created_at->toIso8601String(),
                ]);
            },
            subjectType: is_string($targetType) ? $targetType : 'proposal',
            subjectId: is_string($targetId) ? $targetId : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'proposal_type' => $schema->string()->enum([
                'branch_memory_update',
                'task_create',
                'task_update',
                'note_create',
                'note_update',
                'session_summary_update',
                'technical_decision',
                'next_action',
            ])->required(),
            'title' => $schema->string()->description('Short human-readable summary of the proposal.')->required(),
            'description' => $schema->string()->description('Detailed explanation or rationale for the human reviewer.'),
            'target_type' => $schema->string()->enum(['branch', 'task', 'note', 'session'])->required(),
            'target_id' => $schema->string()->description('UUID of the target entity.')->required(),
            'payload' => $schema->object()->description('Structured proposal payload matching the proposal_type contract.')->required(),
            'context' => $schema->object()->description('Optional supporting context (files, commits, observations).'),
            'expected_version' => $schema->integer()->description('Optional expected branch memory version for conflict detection.'),
            'expires_at' => $schema->string()->description('Optional ISO-8601 expiration timestamp.'),
        ];
    }
}
