<?php

declare(strict_types=1);

namespace App\Application\Sessions\DTOs;

use JsonSerializable;

final readonly class BranchResumeContext implements JsonSerializable
{
    public const int CURRENT_SCHEMA_VERSION = 1;

    /**
     * @param  array<string, string|null>  $project
     * @param  array<string, string|bool|null>  $repository
     * @param  array<string, string|bool|null>|null  $worktree
     * @param  array<string, string|bool|null>  $branch
     * @param  array<string, mixed>|null  $branchMemory
     * @param  list<array<string, mixed>>  $openTasks
     * @param  list<array<string, mixed>>  $recentNotes
     * @param  list<array<string, string|null>>  $recentCommits
     * @param  list<array<string, mixed>>  $recentGitEvents
     * @param  array<string, mixed>|null  $lastSession
     */
    public function __construct(
        public array $project,
        public array $repository,
        public ?array $worktree,
        public array $branch,
        public ?array $branchMemory,
        public array $openTasks,
        public array $recentNotes,
        public array $recentCommits,
        public array $recentGitEvents,
        public ?array $lastSession,
        public ?string $nextAction,
        public string $generatedAt,
        public int $schemaVersion = self::CURRENT_SCHEMA_VERSION,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'schema_version' => $this->schemaVersion,
            'project' => $this->project,
            'repository' => $this->repository,
            'worktree' => $this->worktree,
            'branch' => $this->branch,
            'branch_memory' => $this->branchMemory,
            'open_tasks' => $this->openTasks,
            'recent_notes' => $this->recentNotes,
            'recent_commits' => $this->recentCommits,
            'recent_git_events' => $this->recentGitEvents,
            'last_session' => $this->lastSession,
            'next_action' => $this->nextAction,
            'generated_at' => $this->generatedAt,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
