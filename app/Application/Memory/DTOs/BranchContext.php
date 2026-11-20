<?php

declare(strict_types=1);

namespace App\Application\Memory\DTOs;

use JsonSerializable;

final readonly class BranchContext implements JsonSerializable
{
    /**
     * @param  array<string, string|null>  $project
     * @param  array<string, string|bool|null>  $repository
     * @param  array<string, string|bool|null>  $branch
     * @param  array<string, mixed>|null  $memory
     * @param  list<array<string, mixed>>|null  $tasks
     * @param  list<array<string, mixed>>|null  $notes
     * @param  list<string>  $technicalDecisions
     * @param  list<array<string, string|null>>|null  $recentCommits
     */
    public function __construct(
        public array $project,
        public array $repository,
        public array $branch,
        public ?array $memory,
        public ?array $tasks,
        public ?array $notes,
        public array $technicalDecisions,
        public ?array $recentCommits,
        public ?string $lastActivityAt,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'project' => $this->project,
            'repository' => $this->repository,
            'branch' => $this->branch,
            'memory' => $this->memory,
            'tasks' => $this->tasks,
            'notes' => $this->notes,
            'technical_decisions' => $this->technicalDecisions,
            'recent_commits' => $this->recentCommits,
            'last_activity_at' => $this->lastActivityAt,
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
