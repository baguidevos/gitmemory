<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Domain\Branches\Models\Branch;
use App\Domain\Tasks\Enums\TaskStatus;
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

#[Name('list_tasks')]
#[Description('List tasks associated with a branch, optionally filtered by status.')]
#[IsReadOnly]
#[IsIdempotent]
final class ListTasksTool extends Tool
{
    public function __construct(
        private readonly McpToolExecutor $executor,
    ) {}

    public function handle(Request $request): Response|ResponseFactory
    {
        $branchId = $request->get('branch_id');

        return $this->executor->executeTool(
            request: $request,
            toolName: 'list_tasks',
            requiredAbility: 'read',
            operation: function () use ($request): Response|ResponseFactory {
                $validated = $request->validate([
                    'branch_id' => ['required', 'uuid'],
                    'status' => ['sometimes', 'string', Rule::enum(TaskStatus::class)],
                    'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
                ]);

                $branch = Branch::query()->whereKey((string) $validated['branch_id'])->first();

                if ($branch === null) {
                    return Response::error('[BRANCH_NOT_FOUND] The specified branch was not found.');
                }

                $query = $branch->tasks();

                if (isset($validated['status']) && is_string($validated['status'])) {
                    $query->where('status', $validated['status']);
                }

                $limit = isset($validated['limit']) && is_numeric($validated['limit']) ? (int) $validated['limit'] : 25;

                $tasks = $query->limit($limit)->get()->map(static fn ($task): array => [
                    'id' => $task->id,
                    'title' => $task->title,
                    'description' => $task->description,
                    'status' => $task->status->value,
                    'priority' => $task->priority?->value,
                    'source' => $task->source->value,
                    'position' => $task->position,
                ])->values()->all();

                return Response::structured([
                    'branch_id' => $branch->id,
                    'count' => count($tasks),
                    'tasks' => $tasks,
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
            'status' => $schema->string()->enum(['pending', 'in_progress', 'completed', 'cancelled'])->description('Optional status filter.'),
            'limit' => $schema->integer()->description('Maximum tasks (1-50).')->default(25),
        ];
    }
}
