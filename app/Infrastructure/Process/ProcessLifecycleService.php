<?php

declare(strict_types=1);

namespace App\Infrastructure\Process;

use Carbon\CarbonImmutable;
use Symfony\Component\Process\Process;

final class ProcessLifecycleService
{
    public function __construct(
        private readonly ?string $pidDirectory = null,
    ) {}

    public function registerProcess(string $serviceName, int $pid): void
    {
        $directory = $this->ensurePidDirectory();
        $payload = [
            'service' => $serviceName,
            'pid' => $pid,
            'started_at' => CarbonImmutable::now()->toIso8601String(),
            'os' => PHP_OS_FAMILY,
        ];

        file_put_contents(
            $directory.DIRECTORY_SEPARATOR.$this->sanitizeServiceName($serviceName).'.pid.json',
            json_encode($payload, JSON_THROW_ON_ERROR),
        );
    }

    public function getRegisteredPid(string $serviceName): ?int
    {
        $filePath = $this->pidFilePath($serviceName);

        if (! is_file($filePath)) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents($filePath), true);

        if (! is_array($decoded) || ! is_int($decoded['pid'] ?? null)) {
            return null;
        }

        return $decoded['pid'];
    }

    public function isServiceRunning(string $serviceName): bool
    {
        $pid = $this->getRegisteredPid($serviceName);

        if ($pid === null) {
            return false;
        }

        if ($this->isProcessAlive($pid)) {
            return true;
        }

        $this->clearRegistration($serviceName);

        return false;
    }

    public function isProcessAlive(int $pid): bool
    {
        if ($pid <= 0) {
            return false;
        }

        if (PHP_OS_FAMILY === 'Windows') {
            $probe = new Process(['tasklist', '/FI', 'PID eq '.$pid, '/FO', 'CSV', '/NH'], timeout: 5);
            $probe->run();

            if (! $probe->isSuccessful()) {
                return false;
            }

            return str_contains($probe->getOutput(), '"'.$pid.'"');
        }

        if (function_exists('posix_kill')) {
            return @posix_kill($pid, 0);
        }

        $probe = new Process(['kill', '-0', (string) $pid], timeout: 5);
        $probe->run();

        return $probe->isSuccessful();
    }

    public function terminatePid(int $pid, int $gracefulWaitMs = 1500): bool
    {
        if ($pid <= 0) {
            return false;
        }

        if (PHP_OS_FAMILY === 'Windows') {
            $gracefulKill = new Process(['taskkill', '/PID', (string) $pid, '/T'], timeout: 10);
            $gracefulKill->run();

            if ($this->waitForProcessExit($pid, $gracefulWaitMs)) {
                return true;
            }

            $forcedKill = new Process(['taskkill', '/PID', (string) $pid, '/T', '/F'], timeout: 10);
            $forcedKill->run();

            return $forcedKill->isSuccessful() || ! $this->isProcessAlive($pid);
        }

        $gracefulKill = new Process(['kill', '-TERM', (string) $pid], timeout: 10);
        $gracefulKill->run();

        if ($this->waitForProcessExit($pid, $gracefulWaitMs)) {
            return true;
        }

        $forcedKill = new Process(['kill', '-KILL', (string) $pid], timeout: 10);
        $forcedKill->run();

        return $forcedKill->isSuccessful() || ! $this->isProcessAlive($pid);
    }

    private function waitForProcessExit(int $pid, int $timeoutMs): bool
    {
        $elapsedMs = 0;
        $stepMs = 150;

        while ($elapsedMs < $timeoutMs) {
            if (! $this->isProcessAlive($pid)) {
                return true;
            }

            usleep($stepMs * 1000);
            $elapsedMs += $stepMs;
        }

        return ! $this->isProcessAlive($pid);
    }

    public function stopService(string $serviceName): bool
    {
        $pid = $this->getRegisteredPid($serviceName);

        if ($pid === null) {
            return false;
        }

        $stopped = ! $this->isProcessAlive($pid) || $this->terminatePid($pid);
        $this->clearRegistration($serviceName);

        return $stopped;
    }

    public function clearRegistration(string $serviceName): void
    {
        $filePath = $this->pidFilePath($serviceName);

        if (is_file($filePath)) {
            @unlink($filePath);
        }
    }

    /**
     * @return list<string>
     */
    public function cleanupStaleProcesses(): array
    {
        $directory = $this->ensurePidDirectory();
        $cleaned = [];

        foreach (glob($directory.DIRECTORY_SEPARATOR.'*.pid.json') ?: [] as $pidFile) {
            $decoded = json_decode((string) file_get_contents($pidFile), true);

            if (! is_array($decoded) || ! is_int($decoded['pid'] ?? null) || ! is_string($decoded['service'] ?? null)) {
                @unlink($pidFile);

                continue;
            }

            if (! $this->isProcessAlive($decoded['pid'])) {
                @unlink($pidFile);
                $cleaned[] = $decoded['service'];
            }
        }

        return $cleaned;
    }

    private function pidFilePath(string $serviceName): string
    {
        return $this->ensurePidDirectory().DIRECTORY_SEPARATOR.$this->sanitizeServiceName($serviceName).'.pid.json';
    }

    private function ensurePidDirectory(): string
    {
        $directory = $this->pidDirectory ?? storage_path('app/git-memory/pids');

        if (! is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        return $directory;
    }

    private function sanitizeServiceName(string $serviceName): string
    {
        return preg_replace('/[^A-Za-z0-9_-]/', '_', $serviceName) ?? 'service';
    }
}
