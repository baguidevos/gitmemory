<?php

declare(strict_types=1);

namespace App\Application\Memory\Actions;

use App\Application\Memory\Services\MemorySearchService;
use App\Domain\Memory\Exceptions\MemoryException;
use App\Domain\Tasks\Enums\TaskPriority;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Tasks\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class UpdateBranchTask
{
    public function __construct(
        private readonly MemorySearchService $searchService,
    ) {}

    public function execute(
        Task $task,
        ?string $title = null,
        ?string $description = null,
        bool $clearDescription = false,
        ?TaskStatus $status = null,
        ?TaskPriority $priority = null,
        bool $clearPriority = false,
        ?int $position = null,
    ): Task {
        if ($title !== null && trim($title) === '') {
            throw MemoryException::invalidContent('Task title must not be empty.', 'title');
        }

        return DB::transaction(function () use (
            $task,
            $title,
            $description,
            $clearDescription,
            $status,
            $priority,
            $clearPriority,
            $position,
        ): Task {
            $updates = [];

            if ($title !== null) {
                $updates['title'] = trim($title);
            }

            if ($clearDescription) {
                $updates['description'] = null;
            } elseif ($description !== null) {
                $updates['description'] = trim($description) !== '' ? trim($description) : null;
            }

            if ($clearPriority) {
                $updates['priority'] = null;
            } elseif ($priority !== null) {
                $updates['priority'] = $priority;
            }

            if ($position !== null) {
                $updates['position'] = max(0, $position);
            }

            if ($status !== null) {
                $updates['status'] = $status;
                $updates['completed_at'] = $status === TaskStatus::Completed
                    ? ($task->completed_at ?? CarbonImmutable::now())
                    : null;
            }

            if ($updates !== []) {
                $task->forceFill($updates)->save();
            }

            $task->refresh();
            $this->searchService->indexTask($task);

            return $task;
        });
    }
}
