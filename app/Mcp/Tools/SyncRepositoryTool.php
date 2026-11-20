<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Application\Synchronization\Services\RepositorySyncService;
use App\Domain\Repositories\Models\Repository;
use App\Mcp\Support\McpToolExecutor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('sync_repository')]
#[Description('Synchronize a registered repository branches, worktrees, and commits with Git (requires explicit sync permission).')]
final class SyncRepositoryTool extends Tool
{
    public function __construct(
        private readonly McpToolExecutor $executor,
        private readonly RepositorySyncService $syncService,
    ) {}

    public function handle(Request $request): Response|ResponseFactory
    {
        $repositoryId = $request->get('repository_id');

        return $this->executor->executeTool(
            request: $request,
            toolName: 'sync_repository',
            requiredAbility: 'sync',
            operation: function () use ($request): Response|ResponseFactory {
                $validated = $request->validate([
                    'repository_id' => ['required', 'uuid'],
                    'include_remote_branches' => ['sometimes', 'boolean'],
                ]);

                $repository = Repository::query()->whereKey((string) $validated['repository_id'])->first();

                if ($repository === null) {
                    return Response::error('[REPOSITORY_NOT_FOUND] The specified repository was not found.');
                }

                $includeRemote = array_key_exists('include_remote_branches', $validated)
                    ? (bool) $validated['include_remote_branches']
                    : null;

                $report = $this->syncService->syncFull($repository, includeRemoteBranches: $includeRemote);
                $branchReport = $report->branchReport;

                return Response::structured([
                    'repository_id' => $repository->id,
                    'was_available' => $report->wasAvailable,
                    'was_skipped_due_to_lock' => $report->wasSkippedDueToLock,
                    'branches_created' => $branchReport !== null ? $branchReport->branchesCreated : 0,
                    'branches_updated' => $branchReport !== null ? $branchReport->branchesUpdated : 0,
                    'worktrees_synced' => $branchReport !== null ? $branchReport->worktreesSynced : 0,
                ]);
            },
            subjectType: 'repository',
            subjectId: is_string($repositoryId) ? $repositoryId : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'repository_id' => $schema->string()->description('Target repository UUID.')->required(),
            'include_remote_branches' => $schema->boolean()->description('Include already-known remote tracking refs (never runs git fetch).')->default(false),
        ];
    }
}
