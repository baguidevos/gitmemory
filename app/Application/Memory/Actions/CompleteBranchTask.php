<?php

declare(strict_types=1);

namespace App\Application\Memory\Actions;

use App\Application\Memory\Services\MemorySearchService;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Tasks\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class CompleteBranchTask
{
    public function __construct(
        private readonly MemorySearchService $searchService,
    ) {}

    public function execute(Task $task): Task
    {
        return DB::transaction(function () use ($task): Task {
            $task->forceFill([
                'status' => TaskStatus::Completed,
                'completed_at' => $task->completed_at ?? CarbonImmutable::now(),
            ])->save();

            $task->refresh();
            $this->searchService->indexTask($task);

            return $task;
        });
    }
}
