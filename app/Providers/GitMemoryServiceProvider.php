<?php

declare(strict_types=1);

namespace App\Providers;

use App\Infrastructure\Desktop\BinaryPathResolver;
use App\Infrastructure\Desktop\DesktopDependencyChecker;
use App\Infrastructure\Desktop\DesktopEnvironment;
use App\Infrastructure\Desktop\DesktopProcessManager;
use App\Infrastructure\Desktop\DesktopRuntimeManager;
use App\Infrastructure\Desktop\DesktopUpdateManager;
use App\Infrastructure\Git\Clients\NativeGitClient;
use App\Infrastructure\Git\Contracts\GitClientInterface;
use App\Infrastructure\Process\ProcessLifecycleService;
use App\Infrastructure\Search\Contracts\MemorySearchIndexInterface;
use App\Infrastructure\Search\Fts5MemorySearchIndex;
use App\Infrastructure\Watcher\Adapters\NodeFsRepositoryWatcher;
use App\Infrastructure\Watcher\Contracts\RepositoryWatcherInterface;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Native\Desktop\Events\AutoUpdater\Error as AutoUpdaterError;
use Native\Desktop\Events\AutoUpdater\UpdateAvailable;
use Native\Desktop\Events\AutoUpdater\UpdateDownloaded;
use Native\Desktop\Events\AutoUpdater\UpdateNotAvailable;
use Native\Desktop\Events\Windows\WindowClosed;

final class GitMemoryServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('api-local', function (Request $request): Limit {
            $configured = config('git-memory.api.rate_limit_per_minute', 120);
            $perMinute = is_numeric($configured) ? max(10, (int) $configured) : 120;
            $key = $request->user()?->getAuthIdentifier() ?? $request->ip() ?? 'local';

            return Limit::perMinute($perMinute)->by((string) $key);
        });

        Event::listen(WindowClosed::class, function (WindowClosed $event): void {
            if ($event->id === 'main') {
                $this->app->make(DesktopRuntimeManager::class)->shutdown();
            }
        });

        Event::listen(UpdateAvailable::class, function (UpdateAvailable $event): void {
            $this->app->make(DesktopUpdateManager::class)->markUpdateAvailable($event->version, $event->releaseDate);
        });

        Event::listen(UpdateDownloaded::class, function (UpdateDownloaded $event): void {
            $this->app->make(DesktopUpdateManager::class)->markUpdateDownloaded($event->version, $event->releaseDate);
        });

        Event::listen(UpdateNotAvailable::class, function (): void {
            $this->app->make(DesktopUpdateManager::class)->markUpToDate();
        });

        Event::listen(AutoUpdaterError::class, function (AutoUpdaterError $event): void {
            $message = is_string($event->message ?? null) ? $event->message : 'Erreur lors de la vérification des mises à jour.';
            $this->app->make(DesktopUpdateManager::class)->markError($message);
        });
    }

    public function register(): void
    {
        $this->app->singleton(DesktopEnvironment::class);
        $this->app->singleton(BinaryPathResolver::class);
        $this->app->singleton(ProcessLifecycleService::class, fn (): ProcessLifecycleService => new ProcessLifecycleService);
        $this->app->singleton(DesktopProcessManager::class);
        $this->app->singleton(DesktopDependencyChecker::class);
        $this->app->singleton(DesktopRuntimeManager::class);
        $this->app->singleton(DesktopUpdateManager::class);

        $this->app->singleton(GitClientInterface::class, function (): GitClientInterface {
            $binary = config('git-memory.git.binary', 'git');
            $timeout = config('git-memory.git.timeout_seconds', 15);
            $resolvedBinary = $this->app->make(BinaryPathResolver::class)->resolveGitExecutable(
                is_string($binary) ? $binary : 'git',
            );

            return new NativeGitClient(
                binary: $resolvedBinary,
                timeoutSeconds: is_numeric($timeout) ? (int) $timeout : 15,
            );
        });

        $this->app->singleton(MemorySearchIndexInterface::class, Fts5MemorySearchIndex::class);

        $this->app->singleton(RepositoryWatcherInterface::class, function (): RepositoryWatcherInterface {
            $nodeBinary = config('git-memory.watcher.node_binary', 'node');
            $debounceMs = config('git-memory.watcher.debounce_ms', 150);
            $resolvedNode = $this->app->make(BinaryPathResolver::class)->resolveNodeExecutable(
                is_string($nodeBinary) ? $nodeBinary : 'node',
            );

            return new NodeFsRepositoryWatcher(
                processLifecycle: $this->app->make(ProcessLifecycleService::class),
                nodeBinary: $resolvedNode,
                debounceMs: is_numeric($debounceMs) ? (int) $debounceMs : 150,
            );
        });
    }
}
