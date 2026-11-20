<?php

declare(strict_types=1);

namespace App\Infrastructure\Watcher;

use App\Domain\Branches\Models\Branch;
use App\Domain\Events\GitEventReceived;
use App\Domain\Events\Models\GitEvent;
use App\Domain\Repositories\Models\Repository;
use App\Domain\Worktrees\Models\Worktree;
use App\Infrastructure\Filesystem\PathNormalizer;
use App\Infrastructure\Git\Contracts\GitClientInterface;
use App\Infrastructure\Git\Exceptions\GitException;
use App\Infrastructure\Watcher\DTOs\CollectedEventResult;
use App\Infrastructure\Watcher\DTOs\IncomingGitEvent;
use App\Jobs\ProcessGitEventJob;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;

final class GitEventCollector
{
    public function __construct(
        private readonly GitClientInterface $gitClient,
    ) {}

    public function collect(IncomingGitEvent $incomingEvent, ?bool $dispatchAsync = null): CollectedEventResult
    {
        if (trim($incomingEvent->repositoryPath) === '' || trim($incomingEvent->source) === '') {
            return new CollectedEventResult(
                gitEvent: null,
                ignoredReason: 'INVALID_EVENT_DATA',
            );
        }

        $repository = $this->resolveRepository($incomingEvent->repositoryPath);

        if ($repository === null) {
            return new CollectedEventResult(
                gitEvent: null,
                ignoredReason: 'UNKNOWN_REPOSITORY',
            );
        }

        $worktree = $this->resolveWorktree($repository, $incomingEvent->worktreePath);
        $branch = $this->resolveBranch($repository, $incomingEvent->branchName);
        $occurredAt = $incomingEvent->occurredAt ?? CarbonImmutable::now();

        $eventKey = $this->buildEventKey($repository, $incomingEvent, $occurredAt);
        $existingEvent = GitEvent::query()->where('event_key', $eventKey)->first();

        if ($existingEvent !== null) {
            return new CollectedEventResult(
                gitEvent: $existingEvent,
                wasDuplicate: true,
            );
        }

        $payload = [
            'source' => $incomingEvent->source,
            'repository_path' => $incomingEvent->repositoryPath,
            'worktree_path' => $incomingEvent->worktreePath,
            'branch' => $incomingEvent->branchName,
            'commit_hash' => $incomingEvent->commitHash,
            ...$incomingEvent->payload,
        ];

        try {
            $gitEvent = GitEvent::query()->create([
                'repository_id' => $repository->id,
                'worktree_id' => $worktree?->id,
                'branch_id' => $branch?->id,
                'event_type' => $incomingEvent->eventType,
                'event_key' => $eventKey,
                'payload' => $payload,
                'occurred_at' => $occurredAt,
                'processed_at' => null,
                'created_at' => CarbonImmutable::now(),
            ]);
        } catch (QueryException) {
            $duplicateEvent = GitEvent::query()->where('event_key', $eventKey)->first();

            return new CollectedEventResult(
                gitEvent: $duplicateEvent,
                wasDuplicate: true,
            );
        }

        GitEventReceived::dispatch($gitEvent);

        $shouldDispatch = $dispatchAsync ?? (bool) config('git-memory.events.dispatch_async', true);

        if ($shouldDispatch) {
            ProcessGitEventJob::dispatch($gitEvent->id, $repository->id);
        }

        return new CollectedEventResult(
            gitEvent: $gitEvent,
            wasDuplicate: false,
        );
    }

    private function resolveRepository(string $rawPath): ?Repository
    {
        try {
            $normalizedPath = PathNormalizer::normalize($rawPath);
        } catch (GitException) {
            return null;
        }

        $directRepository = Repository::query()
            ->where('normalized_path', $normalizedPath)
            ->first();

        if ($directRepository !== null) {
            return $directRepository;
        }

        $matchingWorktree = Worktree::query()
            ->with('repository')
            ->where('normalized_path', $normalizedPath)
            ->first();

        if ($matchingWorktree?->repository !== null) {
            return $matchingWorktree->repository;
        }

        if ($this->gitClient->isRepository($rawPath)) {
            $worktrees = $this->gitClient->getWorktrees($rawPath);

            foreach ($worktrees as $worktreeRecord) {
                if ($worktreeRecord->isPrimary) {
                    return Repository::query()
                        ->where('normalized_path', $worktreeRecord->normalizedPath)
                        ->first();
                }
            }
        }

        return null;
    }

    private function resolveWorktree(Repository $repository, ?string $worktreePath): ?Worktree
    {
        if ($worktreePath === null || trim($worktreePath) === '') {
            return null;
        }

        try {
            $normalizedWorktreePath = PathNormalizer::normalize($worktreePath);
        } catch (GitException) {
            return null;
        }

        return Worktree::query()
            ->where('repository_id', $repository->id)
            ->where('normalized_path', $normalizedWorktreePath)
            ->first();
    }

    private function resolveBranch(Repository $repository, ?string $branchName): ?Branch
    {
        if ($branchName === null || trim($branchName) === '') {
            return null;
        }

        return Branch::query()
            ->where('repository_id', $repository->id)
            ->where('name', trim($branchName))
            ->first();
    }

    private function buildEventKey(
        Repository $repository,
        IncomingGitEvent $incomingEvent,
        CarbonImmutable $occurredAt,
    ): string {
        if ($incomingEvent->explicitEventKey !== null && trim($incomingEvent->explicitEventKey) !== '') {
            return substr(trim($incomingEvent->explicitEventKey), 0, 190);
        }

        $fingerprintParts = [
            $repository->id,
            $incomingEvent->eventType->value,
            $incomingEvent->source,
            $incomingEvent->branchName ?? '',
            $incomingEvent->commitHash ?? '',
            $incomingEvent->worktreePath ?? '',
            json_encode($incomingEvent->payload) ?: '',
            $occurredAt->format('Y-m-d\TH:i:s'),
        ];

        return hash('sha256', implode('|', $fingerprintParts));
    }
}
