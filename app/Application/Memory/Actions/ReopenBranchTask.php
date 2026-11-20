<?php

declare(strict_types=1);

namespace App\Application\Memory\Actions;

use App\Application\Memory\Services\MemorySearchService;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Tasks\Models\Task;
use Illuminate\Support\Facades\DB;

final class ReopenBranchTask
{
    public function __construct(
        private readonly MemorySearchService $searchService,
    ) {}

    public function execute(Task $task, TaskStatus $status = TaskStatus::Pending): Task
    {
        $targetStatus = in_array($status, [TaskStatus::Pending, TaskStatus::InProgress], true)
            ? $status
            : TaskStatus::Pending;

        return DB::transaction(function () use ($task, $targetStatus): Task {
            $task->forceFill([
                'status' => $targetStatus,
                'completed_at' => null,
            ])->save();

            $task->refresh();
            $this->searchService->indexTask($task);

            return $task;
        });
    }
}
