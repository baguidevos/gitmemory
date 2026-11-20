<?php

declare(strict_types=1);

namespace App\Application\Memory\Services;

use App\Domain\Branches\Models\Branch;
use App\Domain\Memory\Enums\SearchEntityType;
use App\Domain\Memory\Models\MemoryVersion;
use App\Domain\Notes\Models\Note;
use App\Domain\Tasks\Models\Task;
use App\Infrastructure\Search\Contracts\MemorySearchIndexInterface;
use App\Infrastructure\Search\DTOs\MemorySearchHit;
use Illuminate\Support\Facades\DB;

final class MemorySearchService
{
    public function __construct(
        private readonly MemorySearchIndexInterface $searchIndex,
    ) {}

    /**
     * @return list<MemorySearchHit>
     */
    public function search(
        string $query,
        ?SearchEntityType $entityType = null,
        ?string $branchId = null,
        ?string $repositoryId = null,
        bool $includeDeletedBranches = false,
        int $limit = 20,
    ): array {
        return $this->searchIndex->search(
            query: $query,
            entityType: $entityType,
            branchId: $branchId,
            repositoryId: $repositoryId,
            includeDeletedBranches: $includeDeletedBranches,
            limit: $limit,
        );
    }

    public function indexBranchMemory(Branch $branch, MemoryVersion $latestVersion): void
    {
        $content = $latestVersion->toMemoryContent();
        $title = $content->objective ?? $branch->name;

        $this->searchIndex->upsert(
            entityType: SearchEntityType::Memory,
            entityId: $branch->id,
            branchId: $branch->id,
            repositoryId: $branch->repository_id,
            title: $title,
            body: $content->toSearchableBody(),
        );
    }

    public function indexNote(Note $note, ?Branch $branch = null): void
    {
        $resolvedBranch = $branch ?? $note->branch;

        if ($resolvedBranch === null) {
            return;
        }

        $this->searchIndex->upsert(
            entityType: SearchEntityType::Note,
            entityId: $note->id,
            branchId: $resolvedBranch->id,
            repositoryId: $resolvedBranch->repository_id,
            title: $note->title ?? $note->type->value,
            body: $note->content,
        );
    }

    public function indexTask(Task $task, ?Branch $branch = null): void
    {
        $resolvedBranch = $branch ?? $task->branch;

        if ($resolvedBranch === null) {
            return;
        }

        $bodySegments = array_filter([
            $task->title,
            $task->description,
        ], static fn (?string $segment): bool => $segment !== null && trim($segment) !== '');

        $this->searchIndex->upsert(
            entityType: SearchEntityType::Task,
            entityId: $task->id,
            branchId: $resolvedBranch->id,
            repositoryId: $resolvedBranch->repository_id,
            title: $task->title,
            body: implode("\n", $bodySegments),
        );
    }

    public function removeEntity(SearchEntityType $entityType, string $entityId): void
    {
        $this->searchIndex->delete($entityType, $entityId);
    }

    public function rebuildIndex(): int
    {
        return DB::transaction(function (): int {
            $this->searchIndex->clear();
            $indexedCount = 0;

            $branches = Branch::query()
                ->with('latestMemoryVersion')
                ->get();

            foreach ($branches as $branch) {
                $latestVersion = $branch->latestMemoryVersion;

                if ($latestVersion !== null) {
                    $this->indexBranchMemory($branch, $latestVersion);
                    $indexedCount++;
                }
            }

            Note::query()
                ->with('branch')
                ->chunk(200, function ($notes) use (&$indexedCount): void {
                    foreach ($notes as $note) {
                        $this->indexNote($note, $note->branch);
                        $indexedCount++;
                    }
                });

            Task::query()
                ->with('branch')
                ->chunk(200, function ($tasks) use (&$indexedCount): void {
                    foreach ($tasks as $task) {
                        $this->indexTask($task, $task->branch);
                        $indexedCount++;
                    }
                });

            return $indexedCount;
        });
    }
}
