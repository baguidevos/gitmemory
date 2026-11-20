<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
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

#[Name('list_branches')]
#[Description('List tracked Git branches, optionally filtered by repository_id or status.')]
#[IsReadOnly]
#[IsIdempotent]
final class ListBranchesTool extends Tool
{
    public function __construct(
        private readonly McpToolExecutor $executor,
    ) {}

    public function handle(Request $request): Response|ResponseFactory
    {
        return $this->executor->executeTool($request, 'list_branches', 'read', function () use ($request): ResponseFactory {
            $validated = $request->validate([
                'repository_id' => ['sometimes', 'uuid'],
                'status' => ['sometimes', 'string', Rule::enum(BranchStatus::class)],
                'include_deleted' => ['sometimes', 'boolean'],
                'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            ]);

            $query = Branch::query()
                ->with(['worktrees:id,branch_id,is_primary'])
                ->orderByDesc('last_activity_at');

            if (isset($validated['repository_id']) && is_string($validated['repository_id'])) {
                $query->where('repository_id', $validated['repository_id']);
            }

            if (isset($validated['status']) && is_string($validated['status'])) {
                $query->where('status', $validated['status']);
            }

            if (! (bool) ($validated['include_deleted'] ?? false)) {
                $query->whereNull('deleted_at');
            }

            $limit = isset($validated['limit']) && is_numeric($validated['limit']) ? (int) $validated['limit'] : 25;

            $branches = $query->limit($limit)->get()->map(static fn (Branch $branch): array => [
                'id' => $branch->id,
                'repository_id' => $branch->repository_id,
                'name' => $branch->name,
                'purpose' => $branch->purpose,
                'status' => $branch->status->value,
                'is_merged' => $branch->is_merged,
                'last_activity_at' => $branch->last_activity_at?->toIso8601String(),
                'worktree_ids' => $branch->worktrees->pluck('id')->values()->all(),
            ])->values()->all();

            return Response::structured([
                'count' => count($branches),
                'branches' => $branches,
            ]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'repository_id' => $schema->string()->description('Optional repository UUID filter.'),
            'status' => $schema->string()->description('Optional branch status filter.'),
            'include_deleted' => $schema->boolean()->description('Include branches deleted in Git.')->default(false),
            'limit' => $schema->integer()->description('Maximum number of branches (1-50).')->default(25),
        ];
    }
}
