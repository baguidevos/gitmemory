<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Application\Sessions\Actions\PrepareBranchResume;
use App\Domain\Branches\Models\Branch;
use App\Domain\Worktrees\Models\Worktree;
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

#[Name('prepare_branch_resume')]
#[Description('Build the full structured development resume context for a branch (memory, open tasks, notes, commits, git events, last session, and next action).')]
#[IsReadOnly]
#[IsIdempotent]
final class PrepareBranchResumeTool extends Tool
{
    public function __construct(
        private readonly McpToolExecutor $executor,
        private readonly PrepareBranchResume $prepareBranchResume,
    ) {}

    public function handle(Request $request): Response|ResponseFactory
    {
        $branchId = $request->get('branch_id');

        return $this->executor->executeTool(
            request: $request,
            toolName: 'prepare_branch_resume',
            requiredAbility: 'read',
            operation: function () use ($request): Response|ResponseFactory {
                $validated = $request->validate([
                    'branch_id' => ['required', 'uuid'],
                    'worktree_id' => ['sometimes', 'uuid'],
                ]);

                $branch = Branch::query()->whereKey((string) $validated['branch_id'])->first();

                if ($branch === null) {
                    return Response::error('[BRANCH_NOT_FOUND] The specified branch was not found.');
                }

                $worktree = isset($validated['worktree_id']) && is_string($validated['worktree_id'])
                    ? Worktree::query()->where('repository_id', $branch->repository_id)->whereKey($validated['worktree_id'])->first()
                    : null;

                $context = $this->prepareBranchResume->execute($branch, $worktree);

                return Response::structured($context->toArray());
            },
            subjectType: 'branch',
            subjectId: is_string($branchId) ? $branchId : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'branch_id' => $schema->string()->description('Target branch UUID.')->required(),
            'worktree_id' => $schema->string()->description('Optional worktree UUID.'),
        ];
    }
}
