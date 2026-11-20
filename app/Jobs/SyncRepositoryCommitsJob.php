<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Application\Commits\Services\CommitSynchronizationService;
use App\Domain\Repositories\Models\Repository;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

final class SyncRepositoryCommitsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 180;

    public function __construct(
        public readonly string $repositoryId,
        public readonly int $limitPerBranch = 50,
    ) {}

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('git-memory:repo:'.$this->repositoryId))
                ->releaseAfter(5)
                ->expireAfter(180),
        ];
    }

    public function handle(CommitSynchronizationService $commitSynchronizationService): void
    {
        $repository = Repository::query()->find($this->repositoryId);

        if ($repository === null) {
            return;
        }

        $commitSynchronizationService->syncForRepository($repository, $this->limitPerBranch);
    }
}
