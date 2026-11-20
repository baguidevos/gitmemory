<?php

declare(strict_types=1);

namespace App\Application\Memory\Actions;

use App\Application\Memory\Services\MemorySearchService;
use App\Domain\Branches\Models\Branch;
use App\Domain\Memory\Enums\MemorySource;
use App\Domain\Memory\Exceptions\MemoryException;
use App\Domain\Tasks\Enums\TaskPriority;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Tasks\Models\Task;
use Illuminate\Support\Facades\DB;

final class CreateBranchTask
{
    public function __construct(
        private readonly MemorySearchService $searchService,
    ) {}

    public function execute(
        Branch $branch,
        string $title,
        ?string $description = null,
        TaskStatus $status = TaskStatus::Pending,
        ?TaskPriority $priority = null,
        MemorySource $source = MemorySource::Manual,
        ?int $position = null,
    ): Task {
        $trimmedTitle = trim($title);

        if ($trimmedTitle === '') {
            throw MemoryException::invalidContent('Task title must not be empty.', 'title');
        }

        $normalizedDescription = $description !== null && trim($description) !== '' ? trim($description) : null;

        return DB::transaction(function () use (
            $branch,
            $trimmedTitle,
            $normalizedDescription,
            $status,
            $priority,
            $source,
            $position,
        ): Task {
            $nextPosition = $position ?? ((int) ($branch->tasks()->max('position') ?? -1) + 1);

            $task = Task::query()->create([
                'branch_id' => $branch->id,
                'title' => $trimmedTitle,
                'description' => $normalizedDescription,
                'status' => $status,
                'priority' => $priority,
                'source' => $source,
                'position' => max(0, $nextPosition),
                'completed_at' => $status === TaskStatus::Completed ? now() : null,
            ]);

            $this->searchService->indexTask($task, $branch);

            return $task;
        });
    }
}
