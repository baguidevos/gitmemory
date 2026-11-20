<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Domain\Proposals\Models\AiProposal;
use App\Mcp\Support\McpToolExecutor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_proposal')]
#[Description('Retrieve full details, payload, context, and audit events of a specific AI proposal.')]
#[IsReadOnly]
#[IsIdempotent]
final class GetProposalTool extends Tool
{
    public function __construct(
        private readonly McpToolExecutor $executor,
    ) {}

    public function handle(Request $request): Response|ResponseFactory
    {
        $proposalId = $request->get('proposal_id');

        return $this->executor->executeTool(
            request: $request,
            toolName: 'get_proposal',
            requiredAbility: 'read',
            operation: function () use ($request): Response|ResponseFactory {
                $validated = $request->validate([
                    'proposal_id' => ['required', 'uuid'],
                ]);

                $proposal = AiProposal::query()
                    ->with(['events' => static function ($query): void {
                        $query->orderBy('created_at');
                    }])
                    ->whereKey((string) $validated['proposal_id'])
                    ->first();

                if ($proposal === null) {
                    return Response::error('[PROPOSAL_TARGET_NOT_FOUND] The specified proposal was not found.');
                }

                return Response::structured([
                    'id' => $proposal->id,
                    'agent_connection_id' => $proposal->agent_connection_id,
                    'proposal_type' => $proposal->proposal_type->value,
                    'title' => $proposal->title,
                    'description' => $proposal->description,
                    'status' => $proposal->status->value,
                    'payload' => $proposal->payload,
                    'context' => $proposal->context,
                    'target_type' => $proposal->target_type->value,
                    'target_id' => $proposal->target_id,
                    'expected_version' => $proposal->expected_version,
                    'expires_at' => $proposal->expires_at?->toIso8601String(),
                    'reviewed_at' => $proposal->reviewed_at?->toIso8601String(),
                    'reviewed_by' => $proposal->reviewed_by,
                    'applied_at' => $proposal->applied_at?->toIso8601String(),
                    'applied_by' => $proposal->applied_by,
                    'rejection_reason' => $proposal->rejection_reason,
                    'application_error_code' => $proposal->application_error_code,
                    'application_error_message' => $proposal->application_error_message,
                    'events' => $proposal->events->map(static fn ($event): array => [
                        'id' => $event->id,
                        'event_type' => $event->event_type,
                        'actor_type' => $event->actor_type,
                        'actor_id' => $event->actor_id,
                        'metadata' => $event->metadata,
                        'created_at' => $event->created_at->toIso8601String(),
                    ])->values()->all(),
                    'created_at' => $proposal->created_at->toIso8601String(),
                    'updated_at' => $proposal->updated_at->toIso8601String(),
                ]);
            },
            subjectType: 'proposal',
            subjectId: is_string($proposalId) ? $proposalId : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'proposal_id' => $schema->string()->description('UUID of the AI proposal.')->required(),
        ];
    }
}
