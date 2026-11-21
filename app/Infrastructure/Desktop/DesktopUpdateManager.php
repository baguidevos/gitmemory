<?php

declare(strict_types=1);

namespace App\Infrastructure\Desktop;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Native\Desktop\Facades\AutoUpdater;
use Throwable;

final class DesktopUpdateManager
{
    private const string CACHE_KEY = 'git-memory:desktop-update-state';

    public function __construct(
        private readonly DesktopEnvironment $environment,
        private readonly DesktopRuntimeManager $runtimeManager,
    ) {}

    /**
     * @return array{
     *     status: string,
     *     version: ?string,
     *     release_date: ?string,
     *     checked_at: ?string,
     *     downloaded_at: ?string,
     *     error: ?string,
     *     dismissed: bool
     * }
     */
    public function currentState(): array
    {
        $raw = Cache::get(self::CACHE_KEY);

        if (! is_array($raw)) {
            return [
                'status' => 'idle',
                'version' => null,
                'release_date' => null,
                'checked_at' => null,
                'downloaded_at' => null,
                'error' => null,
                'dismissed' => false,
            ];
        }

        return [
            'status' => is_string($raw['status'] ?? null) ? $raw['status'] : 'idle',
            'version' => is_string($raw['version'] ?? null) ? $raw['version'] : null,
            'release_date' => is_string($raw['release_date'] ?? null) ? $raw['release_date'] : null,
            'checked_at' => is_string($raw['checked_at'] ?? null) ? $raw['checked_at'] : null,
            'downloaded_at' => is_string($raw['downloaded_at'] ?? null) ? $raw['downloaded_at'] : null,
            'error' => is_string($raw['error'] ?? null) ? $raw['error'] : null,
            'dismissed' => (bool) ($raw['dismissed'] ?? false),
        ];
    }

    public function checkForUpdates(): bool
    {
        if (! $this->environment->isNativeDesktop() || ! (bool) config('nativephp.updater.enabled', true)) {
            return false;
        }

        $this->persistState([
            ...$this->currentState(),
            'status' => 'checking',
            'checked_at' => CarbonImmutable::now()->toIso8601String(),
            'error' => null,
        ]);

        try {
            AutoUpdater::checkForUpdates();

            return true;
        } catch (Throwable $exception) {
            $this->markError($exception->getMessage());
            Log::warning('AutoUpdater check failed (non-blocking)', ['message' => $exception->getMessage()]);

            return false;
        }
    }

    public function markUpdateAvailable(string $version, ?string $releaseDate = null): void
    {
        $this->persistState([
            ...$this->currentState(),
            'status' => 'downloading',
            'version' => $version,
            'release_date' => $releaseDate,
            'checked_at' => CarbonImmutable::now()->toIso8601String(),
            'error' => null,
            'dismissed' => false,
        ]);
    }

    public function markUpdateDownloaded(string $version, ?string $releaseDate = null): void
    {
        $this->persistState([
            ...$this->currentState(),
            'status' => 'ready',
            'version' => $version,
            'release_date' => $releaseDate,
            'downloaded_at' => CarbonImmutable::now()->toIso8601String(),
            'error' => null,
            'dismissed' => false,
        ]);
    }

    public function markUpToDate(): void
    {
        $this->persistState([
            ...$this->currentState(),
            'status' => 'up_to_date',
            'checked_at' => CarbonImmutable::now()->toIso8601String(),
            'error' => null,
        ]);
    }

    public function markError(string $message): void
    {
        $this->persistState([
            ...$this->currentState(),
            'status' => 'error',
            'checked_at' => CarbonImmutable::now()->toIso8601String(),
            'error' => $message,
        ]);
    }

    public function dismissRestartBanner(): void
    {
        $this->persistState([
            ...$this->currentState(),
            'dismissed' => true,
        ]);
    }

    public function installAndRestart(): bool
    {
        if ($this->currentState()['status'] !== 'ready') {
            return false;
        }

        $this->runtimeManager->shutdown();

        if ($this->environment->isNativeDesktop()) {
            AutoUpdater::quitAndInstall();
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function persistState(array $state): void
    {
        Cache::forever(self::CACHE_KEY, $state);
    }
}
