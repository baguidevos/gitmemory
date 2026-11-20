<?php

declare(strict_types=1);

namespace App\Providers;

use App\Infrastructure\Git\Clients\NativeGitClient;
use App\Infrastructure\Git\Contracts\GitClientInterface;
use App\Infrastructure\Search\Contracts\MemorySearchIndexInterface;
use App\Infrastructure\Search\Fts5MemorySearchIndex;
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
    }
}
