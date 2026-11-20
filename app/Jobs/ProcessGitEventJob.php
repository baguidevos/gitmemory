<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Application\Synchronization\Services\RepositorySyncService;
use App\Domain\Events\Models\GitEvent;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

final class ProcessGitEventJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    /**
     * @var list<int>
     */
    public array $backoff = [5, 15, 30];

    public function __construct(
        public readonly string $gitEventId,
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

    public function handle(RepositorySyncService $repositorySyncService): void
    {
        $gitEvent = GitEvent::query()->with('repository')->find($this->gitEventId);

        if ($gitEvent === null || $gitEvent->isProcessed()) {
            return;
        }

        $repository = $gitEvent->repository;

        if ($repository === null) {
            $gitEvent->forceFill(['processed_at' => CarbonImmutable::now()])->save();

            return;
        }

        $report = $repositorySyncService->syncIncremental($repository, $gitEvent);

        if ($report->wasSkippedDueToLock) {
            $this->release(5);

            return;
        }

        $gitEvent->forceFill(['processed_at' => CarbonImmutable::now()])->save();
    }
}
