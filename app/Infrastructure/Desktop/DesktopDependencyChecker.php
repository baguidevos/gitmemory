<?php

declare(strict_types=1);

namespace App\Infrastructure\Desktop;

use App\Infrastructure\Process\ProcessLifecycleService;
use App\Support\DisplayPathFormatter;
use Composer\InstalledVersions;
use Illuminate\Support\Facades\DB;
use Throwable;

final class DesktopDependencyChecker
{
    public function __construct(
        private readonly DesktopEnvironment $environment,
        private readonly BinaryPathResolver $binaryResolver,
        private readonly ProcessLifecycleService $processLifecycle,
    ) {}

    /**
     * @return array<string, array<string, mixed>>
     */
    public function collectDiagnostics(): array
    {
        $git = $this->binaryResolver->resolveGit();
        $node = $this->binaryResolver->resolveNode();
        $sqlite = $this->checkSqlite();
        $storage = $this->checkStorage();
        $watcherRunning = $this->processLifecycle->isServiceRunning('watcher-child');

        return [
            'application' => [
                'name' => (string) config('app.name', 'Git Memory'),
                'version' => $this->environment->appVersion(),
                'env' => (string) config('app.env', 'local'),
                'os' => PHP_OS_FAMILY,
            ],
            'nativephp' => [
                'version' => $this->installedPackageVersion('nativephp/desktop'),
                'running' => $this->environment->isNativeDesktop(),
                'mode' => $this->environment->isNativeDesktop() ? 'desktop' : 'web-local',
                'updater_enabled' => (bool) config('nativephp.updater.enabled', true),
                'updater_provider' => (string) config('nativephp.updater.default', 'github'),
            ],
            'php' => [
                'available' => true,
                'version' => PHP_VERSION,
            ],
            'sqlite' => $sqlite,
            'git' => [
                'available' => $git['available'],
                'version' => $git['version'],
                'path' => $git['path'] !== null ? DisplayPathFormatter::shorten($git['path']) : null,
                'error' => $git['error'],
            ],
            'node' => [
                'available' => $node['available'],
                'version' => $node['version'],
                'path' => $node['path'] !== null ? DisplayPathFormatter::shorten($node['path']) : null,
                'error' => $node['error'],
            ],
            'watcher' => [
                'engine' => (string) config('git-memory.watcher.engine', 'node'),
                'running' => $watcherRunning,
                'status' => $watcherRunning ? 'running' : ($node['available'] ? 'standby' : 'degraded_no_node'),
            ],
            'mcp' => [
                'enabled' => (bool) config('git-memory.mcp.enabled', true),
                'stdio_handle' => (string) config('git-memory.mcp.stdio_handle', 'git-memory'),
                'http_path' => (string) config('git-memory.mcp.http_path', '/mcp'),
            ],
            'database' => [
                'path' => DisplayPathFormatter::shorten($this->environment->databasePath()),
                'writable' => $sqlite['available'],
            ],
            'storage' => $storage,
        ];
    }

    public function buildSanitizedReportText(): string
    {
        $diagnostics = $this->collectDiagnostics();
        $lines = [
            '=== Git Memory — Rapport de diagnostic (sans secrets) ===',
            sprintf('Application : %s v%s (%s / %s)', (string) $diagnostics['application']['name'], (string) $diagnostics['application']['version'], (string) $diagnostics['application']['env'], (string) $diagnostics['application']['os']),
            sprintf('NativePHP   : %s (mode: %s, updater: %s)', (string) $diagnostics['nativephp']['version'], (string) $diagnostics['nativephp']['mode'], $diagnostics['nativephp']['updater_enabled'] ? 'activé' : 'désactivé'),
            sprintf('PHP         : %s', (string) $diagnostics['php']['version']),
            sprintf('SQLite      : %s (journal: %s, FTS5: %s)', (string) ($diagnostics['sqlite']['version'] ?? 'erreur'), (string) ($diagnostics['sqlite']['journal_mode'] ?? 'n/a'), ($diagnostics['sqlite']['fts5'] ?? false) ? 'OK' : 'indisponible'),
            sprintf('Git         : %s (%s)', $diagnostics['git']['available'] ? (string) $diagnostics['git']['version'] : 'ABSENT', (string) ($diagnostics['git']['path'] ?? 'non trouvé')),
            sprintf('Node.js     : %s (%s)', $diagnostics['node']['available'] ? (string) $diagnostics['node']['version'] : 'ABSENT', (string) ($diagnostics['node']['path'] ?? 'non trouvé')),
            sprintf('Watcher     : %s (moteur: %s)', (string) $diagnostics['watcher']['status'], (string) $diagnostics['watcher']['engine']),
            sprintf('MCP         : %s (STDIO: %s, HTTP: %s)', $diagnostics['mcp']['enabled'] ? 'activé' : 'désactivé', (string) $diagnostics['mcp']['stdio_handle'], (string) $diagnostics['mcp']['http_path']),
            sprintf('Database    : %s', (string) $diagnostics['database']['path']),
            sprintf('Storage     : %s (libre: %s)', (string) $diagnostics['storage']['path'], (string) ($diagnostics['storage']['free_human'] ?? 'n/a')),
        ];

        return implode("\n", $lines);
    }

    /**
     * @return array{available: bool, version: ?string, journal_mode: ?string, fts5: bool, error: ?string}
     */
    private function checkSqlite(): array
    {
        try {
            $versionRow = DB::selectOne('SELECT sqlite_version() AS version');
            $journalRow = DB::selectOne('PRAGMA journal_mode');
            $fts5Row = DB::selectOne("SELECT sqlite_compileoption_used('ENABLE_FTS5') AS enabled");

            $version = is_object($versionRow) && isset($versionRow->version) ? (string) $versionRow->version : null;
            $journalMode = is_object($journalRow) && isset($journalRow->journal_mode) ? (string) $journalRow->journal_mode : null;
            $fts5 = is_object($fts5Row) && isset($fts5Row->enabled) && (int) $fts5Row->enabled === 1;

            return [
                'available' => true,
                'version' => $version,
                'journal_mode' => $journalMode,
                'fts5' => $fts5,
                'error' => null,
            ];
        } catch (Throwable $exception) {
            return [
                'available' => false,
                'version' => null,
                'journal_mode' => null,
                'fts5' => false,
                'error' => $exception->getMessage(),
            ];
        }
    }

    /**
     * @return array{path: string, writable: bool, free_bytes: ?int, free_human: ?string}
     */
    private function checkStorage(): array
    {
        $path = $this->environment->storagePath();
        $writable = is_dir($path) && is_writable($path);
        $freeBytes = is_dir($path) ? @disk_free_space($path) : false;

        $freeInt = is_float($freeBytes) ? (int) $freeBytes : null;

        return [
            'path' => DisplayPathFormatter::shorten($path),
            'writable' => $writable,
            'free_bytes' => $freeInt,
            'free_human' => $freeInt !== null ? $this->formatBytes($freeInt) : null,
        ];
    }

    private function installedPackageVersion(string $package): string
    {
        if (class_exists(InstalledVersions::class) && InstalledVersions::isInstalled($package)) {
            return InstalledVersions::getPrettyVersion($package) ?? 'installed';
        }

        return 'unknown';
    }

    private function formatBytes(int $bytes): string
    {
        $units = ['o', 'Ko', 'Mo', 'Go', 'To'];
        $value = (float) max(0, $bytes);
        $index = 0;

        while ($value >= 1024 && $index < count($units) - 1) {
            $value /= 1024;
            $index++;
        }

        return sprintf('%.1f %s', $value, $units[$index]);
    }
}
