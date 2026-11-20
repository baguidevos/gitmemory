<?php

declare(strict_types=1);

namespace App\Application\Sessions\DTOs;

final readonly class SessionSummaryData
{
    /**
     * @param  list<string>  $problemsEncountered
     * @param  list<string>  $decisionsTaken
     * @param  list<string>  $completedTasks
     * @param  list<string>  $remainingTasks
     */
    public function __construct(
        public ?string $summary = null,
        public array $problemsEncountered = [],
        public array $decisionsTaken = [],
        public array $completedTasks = [],
        public array $remainingTasks = [],
        public ?string $nextAction = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toDetailsArray(): array
    {
        return [
            'problems_encountered' => $this->problemsEncountered,
            'decisions_taken' => $this->decisionsTaken,
            'completed_tasks' => $this->completedTasks,
            'remaining_tasks' => $this->remainingTasks,
        ];
    }
}
