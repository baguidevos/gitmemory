<?php

declare(strict_types=1);

namespace App\Application\Branches\Services;

use App\Application\Branches\DTOs\BranchDiscoveryReport;
use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
use App\Domain\Repositories\Models\Repository;
use App\Domain\Worktrees\Models\Worktree;
use App\Infrastructure\Git\Contracts\GitClientInterface;
use App\Infrastructure\Git\DTOs\GitBranchRecord;
use App\Infrastructure\Git\DTOs\GitWorktreeRecord;
use App\Infrastructure\Git\Exceptions\GitException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class BranchDiscoveryService
{
    public function __construct(
        private readonly GitClientInterface $gitClient,
    ) {}

    public function discoverForRepository(
        Repository $repository,
        bool $includeRemoteBranches = false,
    ): BranchDiscoveryReport {
        if (! $this->gitClient->isRepository($repository->path)) {
            $repository->forceFill(['is_available' => false])->save();

            throw GitException::notARepository($repository->path);
        }

        $observedAt = CarbonImmutable::now();
        $defaultBranch = $this->gitClient->getDefaultBranch($repository->path);
        $gitBranches = $this->gitClient->getBranches($repository->path, $includeRemoteBranches);
        $gitWorktrees = $this->gitClient->getWorktrees($repository->path);

        return DB::transaction(function () use (
            $repository,
            $observedAt,
            $defaultBranch,
            $gitBranches,
            $gitWorktrees,
        ): BranchDiscoveryReport {
            $existingBranches = $repository->branches()->get()->keyBy('name');
            $activeBranchMap = [];

            $branchesCreated = 0;
            $branchesUpdated = 0;
            $branchesReactivated = 0;

            foreach ($gitBranches as $gitBranch) {
                $existingBranch = $existingBranches->get($gitBranch->name);

                if ($existingBranch === null) {
                    $createdBranch = $this->createBranch($repository, $gitBranch, $defaultBranch, $observedAt);
                    $activeBranchMap[$createdBranch->name] = $createdBranch;
                    $branchesCreated++;

                    continue;
                }

                $wasDeleted = $existingBranch->isDeleted();
                $this->updateBranch($existingBranch, $gitBranch, $defaultBranch, $observedAt);
                $activeBranchMap[$existingBranch->name] = $existingBranch;

                if ($wasDeleted) {
                    $branchesReactivated++;
                } else {
                    $branchesUpdated++;
                }
            }

            $branchesMarkedDeleted = $this->markMissingBranchesDeleted(
                $existingBranches->all(),
                array_keys($activeBranchMap),
                $observedAt,
            );

            $worktreesSynced = $this->syncWorktrees($repository, $gitWorktrees, $activeBranchMap, $observedAt);

            $repository->forceFill([
                'default_branch' => $defaultBranch,
                'last_scanned_at' => $observedAt,
                'is_available' => true,
            ])->save();

            return new BranchDiscoveryReport(
                repository: $repository->refresh(),
                branchesCreated: $branchesCreated,
                branchesUpdated: $branchesUpdated,
                branchesReactivated: $branchesReactivated,
                branchesMarkedDeleted: $branchesMarkedDeleted,
                worktreesSynced: $worktreesSynced,
            );
        });
    }

    private function createBranch(
        Repository $repository,
        GitBranchRecord $gitBranch,
        ?string $defaultBranch,
        CarbonImmutable $observedAt,
    ): Branch {
        return Branch::query()->create([
            'repository_id' => $repository->id,
            'name' => $gitBranch->name,
            'status' => BranchStatus::Detected,
            'first_seen_at' => $observedAt,
            'last_seen_at' => $observedAt,
            'last_activity_at' => $gitBranch->lastCommitAt ?? $observedAt,
            'head_commit' => $gitBranch->headCommit,
            'base_branch' => $defaultBranch,
            'is_remote' => $gitBranch->isRemote,
            'is_merged' => $gitBranch->isMerged,
            'merged_at' => $gitBranch->isMerged ? $observedAt : null,
            'deleted_at' => null,
        ]);
    }

    private function updateBranch(
        Branch $branch,
        GitBranchRecord $gitBranch,
        ?string $defaultBranch,
        CarbonImmutable $observedAt,
    ): void {
        $mergedAt = $branch->merged_at;

        if ($gitBranch->isMerged && $mergedAt === null) {
            $mergedAt = $observedAt;
        } elseif (! $gitBranch->isMerged) {
            $mergedAt = null;
        }

        $lastActivityAt = $branch->last_activity_at;

        if ($gitBranch->lastCommitAt !== null && ($lastActivityAt === null || $gitBranch->lastCommitAt->greaterThan($lastActivityAt))) {
            $lastActivityAt = $gitBranch->lastCommitAt;
        }

        $branch->forceFill([
            'head_commit' => $gitBranch->headCommit,
            'base_branch' => $branch->base_branch ?? $defaultBranch,
            'last_seen_at' => $observedAt,
            'last_activity_at' => $lastActivityAt,
            'is_remote' => $gitBranch->isRemote,
            'is_merged' => $gitBranch->isMerged,
            'merged_at' => $mergedAt,
            'deleted_at' => null,
        ])->save();
    }

    /**
     * @param  array<string, Branch>  $existingBranches
     * @param  list<string>  $observedBranchNames
     */
    private function markMissingBranchesDeleted(
        array $existingBranches,
        array $observedBranchNames,
        CarbonImmutable $observedAt,
    ): int {
        $markedCount = 0;

        foreach ($existingBranches as $branch) {
            if ($branch->isDeleted() || in_array($branch->name, $observedBranchNames, true)) {
                continue;
            }

            $branch->forceFill(['deleted_at' => $observedAt])->save();
            $markedCount++;
        }

        return $markedCount;
    }

    /**
     * @param  list<GitWorktreeRecord>  $gitWorktrees
     * @param  array<string, Branch>  $activeBranchMap
     */
    private function syncWorktrees(
        Repository $repository,
        array $gitWorktrees,
        array $activeBranchMap,
        CarbonImmutable $observedAt,
    ): int {
        $observedNormalizedPaths = [];

        foreach ($gitWorktrees as $gitWorktree) {
            $linkedBranch = $gitWorktree->branchName !== null
                ? ($activeBranchMap[$gitWorktree->branchName] ?? null)
                : null;

            Worktree::query()->updateOrCreate(
                [
                    'repository_id' => $repository->id,
                    'normalized_path' => $gitWorktree->normalizedPath,
                ],
                [
                    'path' => $gitWorktree->path,
                    'branch_id' => $linkedBranch?->id,
                    'head_commit' => $gitWorktree->headCommit,
                    'is_primary' => $gitWorktree->isPrimary,
                    'last_scanned_at' => $observedAt,
                ],
            );

            $observedNormalizedPaths[] = $gitWorktree->normalizedPath;
        }

        if ($observedNormalizedPaths !== []) {
            $repository->worktrees()
                ->whereNotIn('normalized_path', $observedNormalizedPaths)
                ->delete();
        }

        return count($observedNormalizedPaths);
    }
}
