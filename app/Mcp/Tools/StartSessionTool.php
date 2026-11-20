<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Application\Sessions\Actions\StartSession;
use App\Domain\Branches\Models\Branch;
use App\Domain\Worktrees\Models\Worktree;
use App\Mcp\Support\McpExecutionContext;
use App\Mcp\Support\McpToolExecutor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('start_session')]
#[Description('Explicitly start a development session on a worktree (at most one active session per worktree).')]
final class StartSessionTool extends Tool
{
    public function __construct(
        private readonly McpToolExecutor $executor,
        private readonly StartSession $startSession,
    ) {}

    public function handle(Request $request): Response|ResponseFactory
    {
        $worktreeId = $request->get('worktree_id');

        return $this->executor->executeTool(
            request: $request,
            toolName: 'start_session',
            requiredAbility: 'write',
            operation: function (McpExecutionContext $context) use ($request): Response|ResponseFactory {
                $validated = $request->validate([
                    'worktree_id' => ['required', 'uuid'],
                    'branch_id' => ['sometimes', 'nullable', 'uuid'],
                    'objective' => ['sometimes', 'nullable', 'string', 'max:2000'],
                ]);

                $worktree = Worktree::query()->whereKey((string) $validated['worktree_id'])->first();

                if ($worktree === null) {
                    return Response::error('[WORKTREE_NOT_FOUND] The specified worktree was not found.');
                }

                $branch = isset($validated['branch_id']) && is_string($validated['branch_id'])
                    ? Branch::query()->whereKey($validated['branch_id'])->first()
                    : null;

                $session = $this->startSession->execute(
                    worktree: $worktree,
                    branch: $branch,
                    objective: isset($validated['objective']) && is_string($validated['objective']) ? $validated['objective'] : null,
                    initiatedBy: 'agent',
                    agentConnectionId: $context->connection->id,
                );

                return Response::structured([
                    'id' => $session->id,
                    'worktree_id' => $session->worktree_id,
                    'branch_id' => $session->branch_id,
                    'status' => $session->status->value,
                    'initiated_by' => $session->initiated_by,
                    'objective' => $session->objective,
                    'started_at' => $session->started_at->toIso8601String(),
                ]);
            },
            subjectType: 'worktree',
            subjectId: is_string($worktreeId) ? $worktreeId : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'worktree_id' => $schema->string()->description('Target worktree UUID.')->required(),
            'branch_id' => $schema->string()->description('Optional branch UUID if different from worktree default.'),
            'objective' => $schema->string()->description('Optional explicit session objective.'),
        ];
    }
}
