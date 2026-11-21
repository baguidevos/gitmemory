<?php

declare(strict_types=1);

namespace App\Infrastructure\Desktop;

final class DesktopEnvironment
{
    public function isNativeDesktop(): bool
    {
        return (bool) config('nativephp-internal.running', false);
    }

    public function appVersion(): string
    {
        $version = config('nativephp.version', '1.0.0');

        return is_string($version) && trim($version) !== '' ? trim($version) : '1.0.0';
    }

    public function storagePath(): string
    {
        $nativeStorage = config('nativephp-internal.storage_path');

        if ($this->isNativeDesktop() && is_string($nativeStorage) && trim($nativeStorage) !== '') {
            return $nativeStorage;
        }

        return storage_path();
    }

    public function databasePath(): string
    {
        if ($this->isNativeDesktop()) {
            $nativeDb = config('nativephp-internal.database_path');

            if (is_string($nativeDb) && trim($nativeDb) !== '') {
                return $nativeDb;
            }
        }

        $defaultConnection = (string) config('database.default', 'sqlite');
        $configured = config(sprintf('database.connections.%s.database', $defaultConnection));

        if (is_string($configured) && trim($configured) !== '') {
            return $configured;
        }

        return database_path('database.sqlite');
    }

    public function logsPath(): string
    {
        return $this->storagePath().DIRECTORY_SEPARATOR.'logs';
    }

    public function cachePath(): string
    {
        return $this->storagePath().DIRECTORY_SEPARATOR.'framework'.DIRECTORY_SEPARATOR.'cache';
    }

    public function tempPath(): string
    {
        return sys_get_temp_dir();
    }

    /**
     * @return list<string>
     */
    public function ensureRuntimeDirectories(): array
    {
        $required = [
            $this->storagePath(),
            $this->logsPath(),
            $this->cachePath(),
            $this->storagePath().DIRECTORY_SEPARATOR.'framework'.DIRECTORY_SEPARATOR.'sessions',
            $this->storagePath().DIRECTORY_SEPARATOR.'framework'.DIRECTORY_SEPARATOR.'views',
            $this->storagePath().DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'git-memory'.DIRECTORY_SEPARATOR.'pids',
        ];

        $created = [];

        foreach ($required as $directory) {
            if (! is_dir($directory) && @mkdir($directory, 0775, true)) {
                $created[] = $directory;
            }
        }

        return $created;
    }
}
