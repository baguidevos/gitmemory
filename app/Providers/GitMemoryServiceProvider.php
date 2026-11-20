<?php

declare(strict_types=1);

namespace App\Providers;

use App\Infrastructure\Git\Clients\NativeGitClient;
use App\Infrastructure\Git\Contracts\GitClientInterface;
use App\Infrastructure\Process\ProcessLifecycleService;
use App\Infrastructure\Search\Contracts\MemorySearchIndexInterface;
use App\Infrastructure\Search\Fts5MemorySearchIndex;
use App\Infrastructure\Watcher\Adapters\NodeFsRepositoryWatcher;
use App\Infrastructure\Watcher\Contracts\RepositoryWatcherInterface;
use Illuminate\Support\ServiceProvider;

final class GitMemoryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(GitClientInterface::class, function (): GitClientInterface {
            $binary = config('git-memory.git.binary', 'git');
            $timeout = config('git-memory.git.timeout_seconds', 15);

            return new NativeGitClient(
                binary: is_string($binary) ? $binary : 'git',
                timeoutSeconds: is_numeric($timeout) ? (int) $timeout : 15,
            );
        });

        $this->app->singleton(MemorySearchIndexInterface::class, Fts5MemorySearchIndex::class);

        $this->app->singleton(ProcessLifecycleService::class, fn (): ProcessLifecycleService => new ProcessLifecycleService);

        $this->app->singleton(RepositoryWatcherInterface::class, function (): RepositoryWatcherInterface {
            $nodeBinary = config('git-memory.watcher.node_binary', 'node');
            $debounceMs = config('git-memory.watcher.debounce_ms', 150);

            return new NodeFsRepositoryWatcher(
                processLifecycle: $this->app->make(ProcessLifecycleService::class),
                nodeBinary: is_string($nodeBinary) ? $nodeBinary : 'node',
                debounceMs: is_numeric($debounceMs) ? (int) $debounceMs : 150,
            );
        });
    }
}
