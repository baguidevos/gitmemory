<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Application\Memory\Actions\CreateBranchTask;
use App\Domain\Branches\Models\Branch;
use App\Domain\Memory\Enums\MemorySource;
use App\Domain\Tasks\Enums\TaskPriority;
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

#[Name('create_task')]
#[Description('Create an agent-attributed task on a branch.')]
final class CreateTaskTool extends Tool
{
    public function __construct(
        private readonly McpToolExecutor $executor,
        private readonly CreateBranchTask $createBranchTask,
    ) {}

    public function handle(Request $request): Response|ResponseFactory
    {
        $branchId = $request->get('branch_id');

        return $this->executor->executeTool(
            request: $request,
            toolName: 'create_task',
            requiredAbility: 'write',
            operation: function () use ($request): Response|ResponseFactory {
                $validated = $request->validate([
                    'branch_id' => ['required', 'uuid'],
                    'title' => ['required', 'string', 'max:255'],
                    'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
                    'priority' => ['sometimes', 'nullable', 'string', Rule::enum(TaskPriority::class)],
                ]);

                $branch = Branch::query()->whereKey((string) $validated['branch_id'])->first();

                if ($branch === null) {
                    return Response::error('[BRANCH_NOT_FOUND] The specified branch was not found.');
                }

                $task = $this->createBranchTask->execute(
                    branch: $branch,
                    title: is_string($validated['title']) ? $validated['title'] : '',
                    description: isset($validated['description']) && is_string($validated['description']) ? $validated['description'] : null,
                    status: TaskStatus::Pending,
                    priority: isset($validated['priority']) && is_string($validated['priority']) ? TaskPriority::from($validated['priority']) : null,
                    source: MemorySource::Agent,
                );

                return Response::structured([
                    'id' => $task->id,
                    'branch_id' => $task->branch_id,
                    'title' => $task->title,
                    'status' => $task->status->value,
                    'priority' => $task->priority?->value,
                    'source' => $task->source->value,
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
            'title' => $schema->string()->description('Task title.')->required(),
            'description' => $schema->string()->description('Optional task description.'),
            'priority' => $schema->string()->enum(['low', 'medium', 'high', 'critical'])->description('Optional priority.'),
        ];
    }
}
