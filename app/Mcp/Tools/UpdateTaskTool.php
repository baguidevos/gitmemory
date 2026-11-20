<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Application\Memory\Actions\UpdateBranchTask;
use App\Domain\Tasks\Enums\TaskPriority;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Tasks\Models\Task;
use App\Mcp\Support\McpToolExecutor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('update_task')]
#[Description('Update a branch task title, description, status, or priority.')]
final class UpdateTaskTool extends Tool
{
    public function __construct(
        private readonly McpToolExecutor $executor,
        private readonly UpdateBranchTask $updateBranchTask,
    ) {}

    public function handle(Request $request): Response|ResponseFactory
    {
        $taskId = $request->get('task_id');

        return $this->executor->executeTool(
            request: $request,
            toolName: 'update_task',
            requiredAbility: 'write',
            operation: function () use ($request): Response|ResponseFactory {
                $validated = $request->validate([
                    'task_id' => ['required', 'uuid'],
                    'title' => ['sometimes', 'string', 'max:255'],
                    'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
                    'status' => ['sometimes', 'string', Rule::enum(TaskStatus::class)],
                    'priority' => ['sometimes', 'nullable', 'string', Rule::enum(TaskPriority::class)],
                ]);

                $task = Task::query()->whereKey((string) $validated['task_id'])->first();

                if ($task === null) {
                    return Response::error('[TASK_NOT_FOUND] The specified task was not found.');
                }

                $updated = $this->updateBranchTask->execute(
                    task: $task,
                    title: isset($validated['title']) && is_string($validated['title']) ? $validated['title'] : null,
                    description: isset($validated['description']) && is_string($validated['description']) ? $validated['description'] : null,
                    clearDescription: array_key_exists('description', $validated) && $validated['description'] === null,
                    status: isset($validated['status']) && is_string($validated['status']) ? TaskStatus::from($validated['status']) : null,
                    priority: isset($validated['priority']) && is_string($validated['priority']) ? TaskPriority::from($validated['priority']) : null,
                    clearPriority: array_key_exists('priority', $validated) && $validated['priority'] === null,
                );

                return Response::structured([
                    'id' => $updated->id,
                    'branch_id' => $updated->branch_id,
                    'title' => $updated->title,
                    'status' => $updated->status->value,
                    'priority' => $updated->priority?->value,
                    'completed_at' => $updated->completed_at?->toIso8601String(),
                ]);
            },
            subjectType: 'task',
            subjectId: is_string($taskId) ? $taskId : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'task_id' => $schema->string()->description('Target task UUID.')->required(),
            'title' => $schema->string()->description('Updated title.'),
            'description' => $schema->string()->description('Updated description.'),
            'status' => $schema->string()->enum(['pending', 'in_progress', 'completed', 'cancelled']),
            'priority' => $schema->string()->enum(['low', 'medium', 'high', 'critical']),
        ];
    }
}
