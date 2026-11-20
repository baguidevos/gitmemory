<?php

declare(strict_types=1);

namespace App\Application\Synchronization\Services;

use App\Application\Branches\Services\BranchDiscoveryService;
use App\Application\Commits\DTOs\CommitSyncReport;
use App\Application\Commits\Services\CommitSynchronizationService;
use App\Application\Synchronization\DTOs\RepositorySyncReport;
use App\Domain\Branches\Models\Branch;
use App\Domain\Commits\Models\Commit;
use App\Domain\Events\BranchCreated;
use App\Domain\Events\BranchDeleted;
use App\Domain\Events\BranchMerged;
use App\Domain\Events\BranchSwitched;
use App\Domain\Events\CommitDetected;
use App\Domain\Events\Enums\GitEventType;
use App\Domain\Events\Models\GitEvent;
use App\Domain\Events\RepositoryUnavailable;
use App\Domain\Events\WorktreeCreated;
use App\Domain\Events\WorktreeRemoved;
use App\Domain\Repositories\Models\Repository;
use App\Infrastructure\Git\Contracts\GitClientInterface;
use Illuminate\Support\Facades\Cache;

final class RepositorySyncService
{
    public function __construct(
        private readonly GitClientInterface $gitClient,
        private readonly BranchDiscoveryService $branchDiscoveryService,
        private readonly CommitSynchronizationService $commitSynchronizationService,
    ) {}

    public function syncFull(
        Repository $repository,
        ?bool $includeRemoteBranches = null,
        ?int $commitsLimitPerBranch = null,
    ): RepositorySyncReport {
        return $this->withRepositoryLock($repository, 'full', function () use (
            $repository,
            $includeRemoteBranches,
            $commitsLimitPerBranch,
        ): RepositorySyncReport {
            if (! $this->gitClient->isRepository($repository->path)) {
                return $this->markRepositoryUnavailable($repository, 'full');
            }

            $includeRemote = $includeRemoteBranches ?? (bool) config('git-memory.discovery.include_remote_branches', false);
            $configuredLimit = config('git-memory.sync.commits_limit_per_branch', 50);
            $commitsLimit = $commitsLimitPerBranch ?? (is_numeric($configuredLimit) ? (int) $configuredLimit : 50);

            $beforeState = $this->captureRepositorySnapshot($repository);
            $branchReport = $this->branchDiscoveryService->discoverForRepository($repository, $includeRemote);
            $commitReports = $this->commitSynchronizationService->syncForRepository($repository, $commitsLimit);

            $this->dispatchConfirmedDomainEvents($repository, $beforeState, $commitReports);

            return new RepositorySyncReport(
                repository: $repository->refresh(),
                mode: 'full',
                wasAvailable: true,
                wasSkippedDueToLock: false,
                branchReport: $branchReport,
                commitReports: $commitReports,
            );
        });
    }

    public function syncIncremental(Repository $repository, GitEvent $gitEvent): RepositorySyncReport
    {
        return match ($gitEvent->event_type) {
            GitEventType::BranchSwitched,
            GitEventType::BranchCreated,
            GitEventType::BranchDeleted,
            GitEventType::WorktreeCreated,
            GitEventType::WorktreeRemoved => $this->syncBranchesAndWorktreesOnly($repository),
            GitEventType::CommitCreated => $this->syncForCommitEvent($repository, $gitEvent),
            default => $this->syncFull($repository),
        };
    }

    private function syncBranchesAndWorktreesOnly(Repository $repository): RepositorySyncReport
    {
        return $this->withRepositoryLock($repository, 'incremental_branches', function () use ($repository): RepositorySyncReport {
            if (! $this->gitClient->isRepository($repository->path)) {
                return $this->markRepositoryUnavailable($repository, 'incremental_branches');
            }

            $includeRemote = (bool) config('git-memory.discovery.include_remote_branches', false);
            $beforeState = $this->captureRepositorySnapshot($repository);
            $branchReport = $this->branchDiscoveryService->discoverForRepository($repository, $includeRemote);

            $this->dispatchConfirmedDomainEvents($repository, $beforeState, []);

            return new RepositorySyncReport(
                repository: $repository->refresh(),
                mode: 'incremental_branches',
                wasAvailable: true,
                wasSkippedDueToLock: false,
                branchReport: $branchReport,
                commitReports: [],
            );
        });
    }

    private function syncForCommitEvent(Repository $repository, GitEvent $gitEvent): RepositorySyncReport
    {
        return $this->withRepositoryLock($repository, 'incremental_commit', function () use ($repository, $gitEvent): RepositorySyncReport {
            if (! $this->gitClient->isRepository($repository->path)) {
                return $this->markRepositoryUnavailable($repository, 'incremental_commit');
            }

            $includeRemote = (bool) config('git-memory.discovery.include_remote_branches', false);
            $configuredLimit = config('git-memory.sync.commits_limit_per_branch', 50);
            $commitsLimit = is_numeric($configuredLimit) ? (int) $configuredLimit : 50;

            $beforeState = $this->captureRepositorySnapshot($repository);
            $branchReport = $this->branchDiscoveryService->discoverForRepository($repository, $includeRemote);

            $targetBranch = $this->resolveTargetBranchForCommitEvent($repository, $gitEvent);
            $commitReports = [];

            if ($targetBranch !== null) {
                $targetBranch->setRelation('repository', $repository);
                $commitReports[] = $this->commitSynchronizationService->syncForBranch($targetBranch, $commitsLimit);
            } else {
                $commitReports = $this->commitSynchronizationService->syncForRepository($repository, $commitsLimit);
            }

            $this->dispatchConfirmedDomainEvents($repository, $beforeState, $commitReports);

            return new RepositorySyncReport(
                repository: $repository->refresh(),
                mode: 'incremental_commit',
                wasAvailable: true,
                wasSkippedDueToLock: false,
                branchReport: $branchReport,
                commitReports: $commitReports,
            );
        });
    }

    private function resolveTargetBranchForCommitEvent(Repository $repository, GitEvent $gitEvent): ?Branch
    {
        if ($gitEvent->branch_id !== null) {
            return Branch::query()
                ->where('repository_id', $repository->id)
                ->whereKey($gitEvent->branch_id)
                ->whereNull('deleted_at')
                ->first();
        }

        $branchNameFromPayload = $gitEvent->payload['branch'] ?? null;

        if (is_string($branchNameFromPayload) && trim($branchNameFromPayload) !== '') {
            return Branch::query()
                ->where('repository_id', $repository->id)
                ->where('name', trim($branchNameFromPayload))
                ->whereNull('deleted_at')
                ->first();
        }

        $currentBranchName = $this->gitClient->getCurrentBranch($repository->path);

        if ($currentBranchName === null) {
            return null;
        }

        return Branch::query()
            ->where('repository_id', $repository->id)
            ->where('name', $currentBranchName)
            ->whereNull('deleted_at')
            ->first();
    }

    /**
     * @param  callable(): RepositorySyncReport  $operation
     */
    private function withRepositoryLock(Repository $repository, string $mode, callable $operation): RepositorySyncReport
    {
        $configuredSeconds = config('git-memory.sync.lock_seconds', 60);
        $lockSeconds = is_numeric($configuredSeconds) ? max(5, (int) $configuredSeconds) : 60;
        $lock = Cache::lock('git-memory:sync:'.$repository->id, $lockSeconds);

        if (! $lock->get()) {
            return new RepositorySyncReport(
                repository: $repository,
                mode: $mode,
                wasAvailable: $repository->is_available,
                wasSkippedDueToLock: true,
            );
        }

        try {
            return $operation();
        } finally {
            $lock->release();
        }
    }

    private function markRepositoryUnavailable(Repository $repository, string $mode): RepositorySyncReport
    {
        $wasPreviouslyAvailable = $repository->is_available;

        $repository->forceFill(['is_available' => false])->save();

        if ($wasPreviouslyAvailable) {
            RepositoryUnavailable::dispatch($repository);
        }

        return new RepositorySyncReport(
            repository: $repository->refresh(),
            mode: $mode,
            wasAvailable: false,
            wasSkippedDueToLock: false,
        );
    }

    /**
     * @return array{
     *     branches: array<string, array{id: string, is_merged: bool, is_deleted: bool}>,
     *     worktrees: array<string, array{id: string, path: string, branch_id: string|null}>,
     *     commit_ids: array<string, bool>
     * }
     */
    private function captureRepositorySnapshot(Repository $repository): array
    {
        $branches = [];

        foreach ($repository->branches()->get() as $branch) {
            $branches[$branch->name] = [
                'id' => $branch->id,
                'is_merged' => $branch->is_merged,
                'is_deleted' => $branch->isDeleted(),
            ];
        }

        $worktrees = [];

        foreach ($repository->worktrees()->get() as $worktree) {
            $worktrees[$worktree->normalized_path] = [
                'id' => $worktree->id,
                'path' => $worktree->path,
                'branch_id' => $worktree->branch_id,
            ];
        }

        $commitIds = [];

        foreach (Commit::query()->where('repository_id', $repository->id)->pluck('id') as $commitId) {
            $commitIds[(string) $commitId] = true;
        }

        return [
            'branches' => $branches,
            'worktrees' => $worktrees,
            'commit_ids' => $commitIds,
        ];
    }

    /**
     * @param  array{
     *     branches: array<string, array{id: string, is_merged: bool, is_deleted: bool}>,
     *     worktrees: array<string, array{id: string, path: string, branch_id: string|null}>,
     *     commit_ids: array<string, bool>
     * }  $beforeState
     * @param  list<CommitSyncReport>  $commitReports
     */
    private function dispatchConfirmedDomainEvents(
        Repository $repository,
        array $beforeState,
        array $commitReports,
    ): void {
        $currentBranches = $repository->branches()->get();
        $branchesById = $currentBranches->keyBy('id');

        foreach ($currentBranches as $branch) {
            $previous = $beforeState['branches'][$branch->name] ?? null;

            if ($previous === null || ($previous['is_deleted'] && ! $branch->isDeleted())) {
                BranchCreated::dispatch($branch);
            }

            if ($previous !== null && ! $previous['is_deleted'] && $branch->isDeleted()) {
                BranchDeleted::dispatch($branch);
            }

            if ($branch->is_merged && ($previous === null || ! $previous['is_merged'])) {
                BranchMerged::dispatch($branch);
            }
        }

        $currentWorktrees = $repository->worktrees()->get();
        $currentWorktreeKeys = [];

        foreach ($currentWorktrees as $worktree) {
            $currentWorktreeKeys[$worktree->normalized_path] = true;
            $previousWorktree = $beforeState['worktrees'][$worktree->normalized_path] ?? null;

            if ($previousWorktree === null) {
                WorktreeCreated::dispatch($worktree);

                continue;
            }

            if ($previousWorktree['branch_id'] !== $worktree->branch_id && $worktree->branch_id !== null) {
                $previousBranch = $previousWorktree['branch_id'] !== null
                    ? $branchesById->get($previousWorktree['branch_id'])
                    : null;
                $currentBranch = $branchesById->get($worktree->branch_id);

                if ($currentBranch instanceof Branch) {
                    BranchSwitched::dispatch(
                        $worktree,
                        $previousBranch instanceof Branch ? $previousBranch : null,
                        $currentBranch,
                    );
                }
            }
        }

        foreach ($beforeState['worktrees'] as $normalizedPath => $previousWorktree) {
            if (! isset($currentWorktreeKeys[$normalizedPath])) {
                WorktreeRemoved::dispatch($repository, $previousWorktree['path']);
            }
        }

        foreach ($commitReports as $commitReport) {
            if ($commitReport->commitsCreated === 0) {
                continue;
            }

            $newCommits = $commitReport->branch->commits()
                ->orderByDesc('commits.committed_at')
                ->limit($commitReport->commitsCreated + 5)
                ->get();

            foreach ($newCommits as $commit) {
                if (! isset($beforeState['commit_ids'][$commit->id])) {
                    CommitDetected::dispatch($commitReport->branch, $commit);
                }
            }
        }
    }
}
