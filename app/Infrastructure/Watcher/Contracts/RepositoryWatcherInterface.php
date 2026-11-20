<?php

declare(strict_types=1);

namespace App\Infrastructure\Watcher\Contracts;

use App\Infrastructure\Watcher\DTOs\FilesystemChangeSignal;

interface RepositoryWatcherInterface
{
    public function engineName(): string;

    public function isAvailable(): bool;

    public function isRunning(): bool;

    public function watch(string $repositoryId, string $repositoryPath, string $gitDirectory): void;

    public function unwatch(string $repositoryId): void;

    public function start(): void;

    public function stop(): void;

    /**
     * @return list<FilesystemChangeSignal>
     */
    public function poll(): array;
}
