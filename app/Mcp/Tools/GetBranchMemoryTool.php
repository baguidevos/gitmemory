<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Application\Memory\Services\BranchMemoryService;
use App\Domain\Branches\Models\Branch;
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

#[Name('get_branch_memory')]
#[Description('Read the current versioned durable memory of a branch.')]
#[IsReadOnly]
#[IsIdempotent]
final class GetBranchMemoryTool extends Tool
{
    public function __construct(
        private readonly McpToolExecutor $executor,
        private readonly BranchMemoryService $branchMemoryService,
    ) {}

    public function handle(Request $request): Response|ResponseFactory
    {
        $branchId = $request->get('branch_id');

        return $this->executor->executeTool(
            request: $request,
            toolName: 'get_branch_memory',
            requiredAbility: 'read',
            operation: function () use ($request): Response|ResponseFactory {
                $validated = $request->validate([
                    'branch_id' => ['required', 'uuid'],
                ]);

                $branch = Branch::query()->whereKey((string) $validated['branch_id'])->first();

                if ($branch === null) {
                    return Response::error('[BRANCH_NOT_FOUND] The specified branch was not found.');
                }

                $snapshot = $this->branchMemoryService->getCurrentMemory($branch);

                if ($snapshot === null) {
                    return Response::structured([
                        'branch_id' => $branch->id,
                        'memory' => null,
                    ]);
                }

                return Response::structured([
                    'branch_id' => $branch->id,
                    'version' => $snapshot->version,
                    'source' => $snapshot->source->value,
                    'created_by_agent' => $snapshot->createdByAgent,
                    'change_reason' => $snapshot->changeReason,
                    'updated_at' => $snapshot->createdAt->toIso8601String(),
                    'content' => $snapshot->content->toArray(),
                ]);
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
        ];
    }
}
