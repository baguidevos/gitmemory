<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Application\Branches\Services\BranchDiscoveryService;
use App\Domain\Repositories\Models\Repository;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

final class SyncRepositoryWorktreesJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(
        public readonly string $repositoryId,
    ) {}

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('git-memory:repo:'.$this->repositoryId))
                ->releaseAfter(5)
                ->expireAfter(120),
        ];
    }

    public function handle(BranchDiscoveryService $branchDiscoveryService): void
    {
        $repository = Repository::query()->find($this->repositoryId);

        if ($repository === null) {
            return;
        }

        $branchDiscoveryService->discoverForRepository($repository, includeRemoteBranches: false);
    }
}
