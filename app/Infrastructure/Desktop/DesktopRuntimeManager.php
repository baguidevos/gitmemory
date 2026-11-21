<?php

declare(strict_types=1);

namespace App\Infrastructure\Desktop;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class DesktopRuntimeManager
{
    public function __construct(
        private readonly DesktopEnvironment $environment,
        private readonly DesktopProcessManager $processManager,
        private readonly DesktopDependencyChecker $dependencyChecker,
    ) {}

    /**
     * @return array{
     *     created_directories: list<string>,
     *     cleaned_stale_services: list<string>,
     *     migrations_executed: bool,
     *     warnings: list<string>
     * }
     */
    public function boot(): array
    {
        $createdDirectories = $this->environment->ensureRuntimeDirectories();
        $cleanedStale = $this->processManager->cleanupStaleProcesses();
        $warnings = [];
        $migrationsExecuted = false;

        if ($this->environment->isNativeDesktop()) {
            try {
                Artisan::call('migrate', ['--force' => true]);
                $migrationsExecuted = true;
            } catch (Throwable $exception) {
                $warnings[] = 'Migrations SQLite non appliquées au démarrage : '.$exception->getMessage();
                Log::warning('Desktop runtime migration warning', ['message' => $exception->getMessage()]);
            }
        }

        $diagnostics = $this->dependencyChecker->collectDiagnostics();

        if (! ($diagnostics['git']['available'] ?? false)) {
            $warnings[] = 'Git est introuvable sur cette machine. Installez Git pour Windows ou configurez GIT_MEMORY_GIT_BINARY.';
        }

        if (! ($diagnostics['node']['available'] ?? false)) {
            $warnings[] = 'Node.js est absent : le watcher temps réel est en mode dégradé (Git Hooks et synchronisation périodique actifs).';
        }

        return [
            'created_directories' => $createdDirectories,
            'cleaned_stale_services' => $cleanedStale,
            'migrations_executed' => $migrationsExecuted,
            'warnings' => $warnings,
        ];
    }

    /**
     * @return array{stopped_services: list<string>}
     */
    public function shutdown(): array
    {
        $stoppedServices = $this->processManager->stopAllManagedProcesses();

        try {
            if (DB::transactionLevel() === 0) {
                DB::disconnect();
            }
        } catch (Throwable $exception) {
            Log::warning('Desktop runtime DB disconnect warning', ['message' => $exception->getMessage()]);
        }

        return [
            'stopped_services' => $stoppedServices,
        ];
    }
}
