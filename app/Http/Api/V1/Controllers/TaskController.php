<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Controllers;

use App\Application\Memory\Actions\CreateBranchTask;
use App\Application\Memory\Actions\DeleteBranchTask;
use App\Application\Memory\Actions\UpdateBranchTask;
use App\Domain\Branches\Models\Branch;
use App\Domain\Memory\Enums\MemorySource;
use App\Domain\Tasks\Enums\TaskPriority;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Tasks\Models\Task;
use App\Http\Api\V1\Controllers\Concerns\ResolvesPagination;
use App\Http\Api\V1\Requests\StoreTaskRequest;
use App\Http\Api\V1\Requests\UpdateTaskRequest;
use App\Http\Api\V1\Resources\TaskResource;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

final class TaskController extends Controller
{
    use ResolvesPagination;

    public function index(Request $request, Branch $branch): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'status' => ['sometimes', 'string', Rule::enum(TaskStatus::class)],
            'priority' => ['sometimes', 'string', Rule::enum(TaskPriority::class)],
            'search' => ['sometimes', 'string', 'max:200'],
        ]);

        $query = $branch->tasks();

        if (isset($validated['status']) && is_string($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (isset($validated['priority']) && is_string($validated['priority'])) {
            $query->where('priority', $validated['priority']);
        }

        if (isset($validated['search']) && is_string($validated['search']) && trim($validated['search']) !== '') {
            $term = '%'.trim($validated['search']).'%';
            $query->where(function ($subQuery) use ($term): void {
                $subQuery->where('title', 'like', $term)
                    ->orWhere('description', 'like', $term);
            });
        }

        return TaskResource::collection($query->paginate($this->resolvePerPage($request)));
    }

    public function store(StoreTaskRequest $request, Branch $branch, CreateBranchTask $createBranchTask): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        $task = $createBranchTask->execute(
            branch: $branch,
            title: is_string($validated['title'] ?? null) ? $validated['title'] : '',
            description: is_string($validated['description'] ?? null) ? $validated['description'] : null,
            status: is_string($validated['status'] ?? null) ? TaskStatus::from($validated['status']) : TaskStatus::Pending,
            priority: is_string($validated['priority'] ?? null) ? TaskPriority::from($validated['priority']) : null,
            source: is_string($validated['source'] ?? null) ? MemorySource::from($validated['source']) : MemorySource::Manual,
            position: is_numeric($validated['position'] ?? null) ? (int) $validated['position'] : null,
        );

        return (new TaskResource($task))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Task $task): TaskResource
    {
        return new TaskResource($task);
    }

    public function update(UpdateTaskRequest $request, Task $task, UpdateBranchTask $updateBranchTask): TaskResource
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        $updated = $updateBranchTask->execute(
            task: $task,
            title: is_string($validated['title'] ?? null) ? $validated['title'] : null,
            description: is_string($validated['description'] ?? null) ? $validated['description'] : null,
            clearDescription: array_key_exists('description', $validated) && $validated['description'] === null,
            status: is_string($validated['status'] ?? null) ? TaskStatus::from($validated['status']) : null,
            priority: is_string($validated['priority'] ?? null) ? TaskPriority::from($validated['priority']) : null,
            clearPriority: array_key_exists('priority', $validated) && $validated['priority'] === null,
            position: is_numeric($validated['position'] ?? null) ? (int) $validated['position'] : null,
        );

        return new TaskResource($updated);
    }

    public function destroy(Task $task, DeleteBranchTask $deleteBranchTask): Response
    {
        $deleteBranchTask->execute($task);

        return response()->noContent();
    }
}
