<?php

declare(strict_types=1);

namespace App\Infrastructure\Watcher;

use App\Domain\Repositories\Models\Repository;
use App\Infrastructure\Watcher\Contracts\RepositoryWatcherInterface;
use App\Infrastructure\Watcher\DTOs\CollectedEventResult;
use App\Infrastructure\Watcher\Sources\FilesystemEventSource;
use Throwable;

final class WatcherManager
{
    private ?string $lastError = null;

    public function __construct(
        private readonly RepositoryWatchRegistry $registry,
        private readonly RepositoryWatcherInterface $watcher,
        private readonly FilesystemEventSource $eventSource,
    ) {}

    public function addRepository(Repository $repository): bool
    {
        if (! $this->registry->register($repository)) {
            $this->watcher->unwatch($repository->id);

            return false;
        }

        foreach ($this->registry->all() as $target) {
            if ($target['repository_id'] === $repository->id) {
                $this->watcher->watch(
                    $target['repository_id'],
                    $target['repository_path'],
                    $target['git_directory'],
                );
            }
        }

        return true;
    }

    public function removeRepository(string $repositoryId): void
    {
        $this->registry->unregister($repositoryId);
        $this->watcher->unwatch($repositoryId);
    }

    public function start(): void
    {
        $this->lastError = null;
        $this->eventSource->start();
    }

    public function stop(): void
    {
        $this->eventSource->stop();
    }

    public function isRunning(): bool
    {
        return $this->watcher->isRunning();
    }

    public function isAvailable(): bool
    {
        return $this->watcher->isAvailable();
    }

    public function engineName(): string
    {
        return $this->watcher->engineName();
    }

    public function lastError(): ?string
    {
        return $this->lastError;
    }

    /**
     * @return list<array{repository_id: string, repository_path: string, git_directory: string}>
     */
    public function watchedRepositories(): array
    {
        return $this->registry->all();
    }

    /**
     * @return list<CollectedEventResult>
     */
    public function tick(?bool $dispatchAsync = null): array
    {
        try {
            $results = $this->eventSource->pollAndCollect($dispatchAsync);
            $this->lastError = null;

            return $results;
        } catch (Throwable $exception) {
            $this->lastError = $exception->getMessage();

            try {
                $this->watcher->stop();
                $this->watcher->start();
            } catch (Throwable) {
                // Recovery will be retried on the next tick.
            }

            return [];
        }
    }
}
