<?php

declare(strict_types=1);

namespace App\Application\Memory\Services;

use App\Application\Memory\DTOs\BranchContext;
use App\Domain\Branches\Models\Branch;
use App\Domain\Notes\Enums\NoteType;
use App\Domain\Tasks\Enums\TaskStatus;

final class MemoryContextBuilder
{
    public function __construct(
        private readonly BranchMemoryService $branchMemoryService,
    ) {}

    public function build(
        Branch $branch,
        bool $includeTasks = true,
        bool $includeNotes = true,
        bool $includeRecentCommits = true,
        int $recentNotesLimit = 10,
        int $recentCommitsLimit = 10,
        int $tasksLimit = 25,
    ): BranchContext {
        $branch->loadMissing('repository.project');

        $repository = $branch->repository;
        $project = $repository?->project;
        $memorySnapshot = $this->branchMemoryService->getCurrentMemory($branch);

        $memoryPayload = $memorySnapshot !== null
            ? [
                'version' => $memorySnapshot->version,
                'source' => $memorySnapshot->source->value,
                'updated_at' => $memorySnapshot->createdAt->toIso8601String(),
                ...$memorySnapshot->content->toArray(),
            ]
            : null;

        $tasksPayload = $includeTasks
            ? $this->buildActiveTasks($branch, max(1, $tasksLimit))
            : null;

        $notesPayload = $includeNotes
            ? $this->buildRecentNotes($branch, max(1, $recentNotesLimit))
            : null;

        $technicalDecisions = $this->collectTechnicalDecisions(
            $branch,
            $memorySnapshot?->content->technicalDecisions ?? [],
            max(1, $recentNotesLimit),
        );

        $recentCommitsPayload = $includeRecentCommits
            ? $this->buildRecentCommits($branch, max(1, $recentCommitsLimit))
            : null;

        return new BranchContext(
            project: [
                'id' => $project?->id,
                'name' => $project?->name,
                'slug' => $project?->slug,
                'status' => $project?->status->value,
            ],
            repository: [
                'id' => $repository?->id,
                'name' => $repository?->name,
                'path' => $repository?->path,
                'default_branch' => $repository?->default_branch,
                'is_available' => $repository?->is_available,
            ],
            branch: [
                'id' => $branch->id,
                'name' => $branch->name,
                'purpose' => $branch->purpose,
                'status' => $branch->status->value,
                'priority' => $branch->priority?->value,
                'base_branch' => $branch->base_branch,
                'head_commit' => $branch->head_commit,
                'is_remote' => $branch->is_remote,
                'is_merged' => $branch->is_merged,
            ],
            memory: $memoryPayload,
            tasks: $tasksPayload,
            notes: $notesPayload,
            technicalDecisions: $technicalDecisions,
            recentCommits: $recentCommitsPayload,
            lastActivityAt: $branch->last_activity_at?->toIso8601String(),
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildActiveTasks(Branch $branch, int $limit): array
    {
        $tasks = $branch->tasks()
            ->whereIn('status', [TaskStatus::Pending->value, TaskStatus::InProgress->value])
            ->limit($limit)
            ->get();

        $formatted = [];

        foreach ($tasks as $task) {
            $formatted[] = [
                'id' => $task->id,
                'title' => $task->title,
                'description' => $task->description,
                'status' => $task->status->value,
                'priority' => $task->priority?->value,
                'position' => $task->position,
            ];
        }

        return $formatted;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildRecentNotes(Branch $branch, int $limit): array
    {
        $notes = $branch->notes()
            ->limit($limit)
            ->get();

        $formatted = [];

        foreach ($notes as $note) {
            $formatted[] = [
                'id' => $note->id,
                'title' => $note->title,
                'content' => $note->content,
                'type' => $note->type->value,
                'source' => $note->source->value,
                'created_at' => $note->created_at->toIso8601String(),
            ];
        }

        return $formatted;
    }

    /**
     * @param  list<string>  $memoryDecisions
     * @return list<string>
     */
    private function collectTechnicalDecisions(Branch $branch, array $memoryDecisions, int $limit): array
    {
        $noteDecisions = $branch->notes()
            ->where('type', NoteType::TechnicalDecision->value)
            ->limit($limit)
            ->get()
            ->map(static fn ($note): string => $note->title !== null ? $note->title.': '.$note->content : $note->content)
            ->all();

        return array_values(array_unique([...$memoryDecisions, ...$noteDecisions]));
    }

    /**
     * @return list<array<string, string|null>>
     */
    private function buildRecentCommits(Branch $branch, int $limit): array
    {
        $commits = $branch->commits()
            ->orderByDesc('commits.committed_at')
            ->limit($limit)
            ->get();

        $formatted = [];

        foreach ($commits as $commit) {
            $formatted[] = [
                'hash' => $commit->hash,
                'short_hash' => $commit->short_hash,
                'message' => $commit->message,
                'author_name' => $commit->author_name,
                'committed_at' => $commit->committed_at->toIso8601String(),
            ];
        }

        return $formatted;
    }
}
