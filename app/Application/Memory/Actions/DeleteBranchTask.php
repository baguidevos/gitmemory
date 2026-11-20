<?php

declare(strict_types=1);

namespace App\Application\Memory\Actions;

use App\Application\Memory\Services\MemorySearchService;
use App\Domain\Memory\Enums\SearchEntityType;
use App\Domain\Tasks\Models\Task;
use Illuminate\Support\Facades\DB;

final class DeleteBranchTask
{
    public function __construct(
        private readonly MemorySearchService $searchService,
    ) {}

    public function execute(Task $task): void
    {
        DB::transaction(function () use ($task): void {
            $taskId = $task->id;
            $task->delete();
            $this->searchService->removeEntity(SearchEntityType::Task, $taskId);
        });
    }
}
