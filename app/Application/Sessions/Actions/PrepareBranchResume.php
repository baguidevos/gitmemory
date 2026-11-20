<?php

declare(strict_types=1);

namespace App\Application\Sessions\Actions;

use App\Application\Memory\Services\MemoryContextBuilder;
use App\Application\Sessions\DTOs\BranchResumeContext;
use App\Application\Sessions\Services\SessionDurationService;
use App\Domain\Branches\Models\Branch;
use App\Domain\Events\Models\GitEvent;
use App\Domain\Sessions\Models\Session;
use App\Domain\Worktrees\Models\Worktree;
use Carbon\CarbonImmutable;

final class PrepareBranchResume
{
    public function __construct(
        private readonly MemoryContextBuilder $memoryContextBuilder,
        private readonly SessionDurationService $durationService,
    ) {}

    public function execute(
        Branch $branch,
        ?Worktree $worktree = null,
        ?int $recentNotesLimit = null,
        ?int $recentCommitsLimit = null,
        ?int $recentEventsLimit = null,
    ): BranchResumeContext {
        $notesLimit = $recentNotesLimit ?? $this->configInt('git-memory.sessions.resume_recent_notes_limit', 10);
        $commitsLimit = $recentCommitsLimit ?? $this->configInt('git-memory.sessions.resume_recent_commits_limit', 10);
        $eventsLimit = $recentEventsLimit ?? $this->configInt('git-memory.sessions.resume_recent_events_limit', 15);

        $branchContext = $this->memoryContextBuilder->build(
            branch: $branch,
            includeTasks: true,
            includeNotes: true,
            includeRecentCommits: true,
            recentNotesLimit: $notesLimit,
            recentCommitsLimit: $commitsLimit,
        );

        $resolvedWorktree = $worktree ?? $branch->worktrees()->orderByDesc('is_primary')->first();
        $lastSession = $this->findLatestSession($branch, $resolvedWorktree);

        $lastSessionPayload = $lastSession !== null
            ? $this->formatSessionPayload($lastSession)
            : null;

        $recentGitEvents = $this->collectRecentGitEvents($branch, $resolvedWorktree, $eventsLimit);
        $nextAction = $this->resolveNextAction($lastSession, $branchContext->memory);

        return new BranchResumeContext(
            project: $branchContext->project,
            repository: $branchContext->repository,
            worktree: $resolvedWorktree !== null ? [
                'id' => $resolvedWorktree->id,
                'path' => $resolvedWorktree->path,
                'head_commit' => $resolvedWorktree->head_commit,
                'is_primary' => $resolvedWorktree->is_primary,
                'last_scanned_at' => $resolvedWorktree->last_scanned_at?->toIso8601String(),
            ] : null,
            branch: $branchContext->branch,
            branchMemory: $branchContext->memory,
            openTasks: $branchContext->tasks ?? [],
            recentNotes: $branchContext->notes ?? [],
            recentCommits: $branchContext->recentCommits ?? [],
            recentGitEvents: $recentGitEvents,
            lastSession: $lastSessionPayload,
            nextAction: $nextAction,
            generatedAt: CarbonImmutable::now()->toIso8601String(),
        );
    }

    private function findLatestSession(Branch $branch, ?Worktree $worktree): ?Session
    {
        if ($worktree !== null) {
            $worktreeSession = Session::query()
                ->with(['intervals', 'notes'])
                ->where('branch_id', $branch->id)
                ->where('worktree_id', $worktree->id)
                ->orderByDesc('started_at')
                ->first();

            if ($worktreeSession !== null) {
                return $worktreeSession;
            }
        }

        return Session::query()
            ->with(['intervals', 'notes'])
            ->where('branch_id', $branch->id)
            ->orderByDesc('started_at')
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function formatSessionPayload(Session $session): array
    {
        $duration = $this->durationService->calculate($session);

        return [
            'id' => $session->id,
            'worktree_id' => $session->worktree_id,
            'status' => $session->status->value,
            'objective' => $session->objective,
            'summary' => $session->summary,
            'summary_details' => $session->summary_details,
            'next_action' => $session->next_action,
            'started_at' => $session->started_at->toIso8601String(),
            'last_activity_at' => $session->last_activity_at->toIso8601String(),
            'paused_at' => $session->paused_at?->toIso8601String(),
            'ended_at' => $session->ended_at?->toIso8601String(),
            'duration' => $duration->toArray(),
            'notes_count' => $session->notes->count(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function collectRecentGitEvents(Branch $branch, ?Worktree $worktree, int $limit): array
    {
        $query = GitEvent::query()
            ->where('repository_id', $branch->repository_id)
            ->where(function ($subQuery) use ($branch, $worktree): void {
                $subQuery->where('branch_id', $branch->id);

                if ($worktree !== null) {
                    $subQuery->orWhere('worktree_id', $worktree->id);
                }
            })
            ->orderByDesc('occurred_at')
            ->limit(max(1, $limit));

        $events = [];

        foreach ($query->get() as $gitEvent) {
            $events[] = [
                'id' => $gitEvent->id,
                'event_type' => $gitEvent->event_type->value,
                'occurred_at' => $gitEvent->occurred_at->toIso8601String(),
                'processed_at' => $gitEvent->processed_at?->toIso8601String(),
                'source' => is_string($gitEvent->payload['source'] ?? null) ? $gitEvent->payload['source'] : null,
            ];
        }

        return $events;
    }

    /**
     * @param  array<string, mixed>|null  $branchMemory
     */
    private function resolveNextAction(?Session $lastSession, ?array $branchMemory): ?string
    {
        if ($lastSession?->next_action !== null && trim($lastSession->next_action) !== '') {
            return trim($lastSession->next_action);
        }

        $memoryNextAction = $branchMemory['next_action'] ?? null;

        if (is_string($memoryNextAction) && trim($memoryNextAction) !== '') {
            return trim($memoryNextAction);
        }

        return null;
    }

    private function configInt(string $key, int $default): int
    {
        $raw = config($key, $default);

        return is_numeric($raw) ? max(1, (int) $raw) : $default;
    }
}
