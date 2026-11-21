<?php

declare(strict_types=1);

namespace App\Infrastructure\Desktop;

use App\Infrastructure\Process\ProcessLifecycleService;

final class DesktopProcessManager
{
    /** @var list<string> */
    private const array MANAGED_SERVICES = [
        'watcher-child',
        'git-memory-watcher',
        'git-memory-mcp',
    ];

    public function __construct(
        private readonly ProcessLifecycleService $processLifecycle,
    ) {}

    /**
     * @return list<string>
     */
    public function cleanupStaleProcesses(): array
    {
        return $this->processLifecycle->cleanupStaleProcesses();
    }

    public function isRunning(string $serviceName): bool
    {
        return $this->processLifecycle->isServiceRunning($serviceName);
    }

    /**
     * @return list<string>
     */
    public function stopAllManagedProcesses(): array
    {
        $stopped = [];

        foreach (self::MANAGED_SERVICES as $serviceName) {
            if ($this->processLifecycle->stopService($serviceName)) {
                $stopped[] = $serviceName;
            }
        }

        return $stopped;
    }
}
