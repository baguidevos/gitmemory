<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Application\Synchronization\Services\RepositorySyncService;
use App\Domain\Repositories\Models\Repository;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

final class SyncRepositoryJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 180;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 30, 60];

    public function __construct(
        public readonly string $repositoryId,
        public readonly ?bool $includeRemoteBranches = null,
    ) {}

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('git-memory:repo:'.$this->repositoryId))
                ->releaseAfter(10)
                ->expireAfter(180),
        ];
    }

    public function handle(RepositorySyncService $repositorySyncService): void
    {
        $repository = Repository::query()->find($this->repositoryId);

        if ($repository === null) {
            return;
        }

        $report = $repositorySyncService->syncFull($repository, $this->includeRemoteBranches);

        if ($report->wasSkippedDueToLock) {
            $this->release(10);
        }
    }
}
