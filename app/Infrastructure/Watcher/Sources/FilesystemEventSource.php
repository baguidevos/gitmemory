<?php

declare(strict_types=1);

namespace App\Infrastructure\Watcher\Sources;

use App\Domain\Events\Enums\GitEventType;
use App\Infrastructure\Watcher\Contracts\GitEventSourceInterface;
use App\Infrastructure\Watcher\Contracts\RepositoryWatcherInterface;
use App\Infrastructure\Watcher\DTOs\CollectedEventResult;
use App\Infrastructure\Watcher\DTOs\FilesystemChangeSignal;
use App\Infrastructure\Watcher\DTOs\IncomingGitEvent;
use App\Infrastructure\Watcher\GitEventCollector;

final class FilesystemEventSource implements GitEventSourceInterface
{
    public function __construct(
        private readonly RepositoryWatcherInterface $watcher,
        private readonly GitEventCollector $collector,
    ) {}

    public function name(): string
    {
        return 'filesystem_watcher';
    }

    public function start(): void
    {
        $this->watcher->start();
    }

    public function stop(): void
    {
        $this->watcher->stop();
    }

    /**
     * @return list<CollectedEventResult>
     */
    public function pollAndCollect(?bool $dispatchAsync = null): array
    {
        $signals = $this->watcher->poll();
        $results = [];

        foreach ($signals as $signal) {
            $results[] = $this->handleSignal($signal, $dispatchAsync);
        }

        return $results;
    }

    public function handleSignal(FilesystemChangeSignal $signal, ?bool $dispatchAsync = null): CollectedEventResult
    {
        $incomingEvent = new IncomingGitEvent(
            repositoryPath: $signal->repositoryPath,
            eventType: GitEventType::RepositoryChanged,
            source: $this->name(),
            occurredAt: $signal->occurredAt,
            payload: [
                'changed_path' => $signal->changedRelativePath,
                'engine' => $this->watcher->engineName(),
            ],
        );

        return $this->collector->collect($incomingEvent, $dispatchAsync);
    }
}
