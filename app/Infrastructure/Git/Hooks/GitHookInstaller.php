<?php

declare(strict_types=1);

namespace App\Infrastructure\Git\Hooks;

use App\Domain\Repositories\Models\Repository;
use App\Infrastructure\Git\Contracts\GitClientInterface;
use App\Infrastructure\Git\Exceptions\GitException;

final class GitHookInstaller
{
    public const string MANAGED_MARKER = '# GIT-MEMORY-MANAGED-HOOK';

    public const string BACKUP_SUFFIX = '.git-memory-orig';

    /** @var list<string> */
    private const array DEFAULT_HOOKS = [
        'post-checkout',
        'post-commit',
        'post-merge',
        'post-rewrite',
    ];

    public function __construct(
        private readonly GitClientInterface $gitClient,
    ) {}

    public function install(
        Repository $repository,
        ?string $phpBinary = null,
        ?string $artisanPath = null,
    ): HookOperationReport {
        if (! $this->gitClient->isRepository($repository->path)) {
            throw GitException::notARepository($repository->path);
        }

        $hooksDirectory = $this->gitClient->getHooksDirectory($repository->path);
        $resolvedPhp = $this->resolvePhpBinary($phpBinary);
        $resolvedArtisan = $artisanPath ?? base_path('artisan');

        $installed = [];
        $preservedExisting = [];

        foreach ($this->managedHookNames() as $hookName) {
            $hookPath = $hooksDirectory.DIRECTORY_SEPARATOR.$hookName;
            $backupPath = $hookPath.self::BACKUP_SUFFIX;

            if (is_file($hookPath) && ! $this->isManagedHookFile($hookPath)) {
                if (! is_file($backupPath)) {
                    rename($hookPath, $backupPath);
                    $preservedExisting[] = $hookName;
                }
            }

            $script = $this->buildRelayScript(
                hookName: $hookName,
                phpBinary: $resolvedPhp,
                artisanPath: $resolvedArtisan,
                repositoryPath: $repository->path,
            );

            file_put_contents($hookPath, $script);
            @chmod($hookPath, 0755);
            $installed[] = $hookName;
        }

        return new HookOperationReport(
            hooksDirectory: $hooksDirectory,
            installed: $installed,
            preservedExisting: $preservedExisting,
        );
    }

    public function remove(Repository $repository): HookOperationReport
    {
        if (! $this->gitClient->isRepository($repository->path)) {
            throw GitException::notARepository($repository->path);
        }

        $hooksDirectory = $this->gitClient->getHooksDirectory($repository->path);
        $removed = [];
        $restoredExisting = [];
        $skipped = [];

        foreach ($this->managedHookNames() as $hookName) {
            $hookPath = $hooksDirectory.DIRECTORY_SEPARATOR.$hookName;
            $backupPath = $hookPath.self::BACKUP_SUFFIX;

            if (! is_file($hookPath)) {
                $skipped[] = $hookName;

                continue;
            }

            if (! $this->isManagedHookFile($hookPath)) {
                $skipped[] = $hookName;

                continue;
            }

            unlink($hookPath);
            $removed[] = $hookName;

            if (is_file($backupPath)) {
                rename($backupPath, $hookPath);
                @chmod($hookPath, 0755);
                $restoredExisting[] = $hookName;
            }
        }

        return new HookOperationReport(
            hooksDirectory: $hooksDirectory,
            removed: $removed,
            restoredExisting: $restoredExisting,
            skipped: $skipped,
        );
    }

    /**
     * @return array<string, string>
     */
    public function inspect(Repository $repository): array
    {
        if (! $this->gitClient->isRepository($repository->path)) {
            return [];
        }

        $hooksDirectory = $this->gitClient->getHooksDirectory($repository->path);
        $statuses = [];

        foreach ($this->managedHookNames() as $hookName) {
            $hookPath = $hooksDirectory.DIRECTORY_SEPARATOR.$hookName;

            if (! is_file($hookPath)) {
                $statuses[$hookName] = 'missing';
            } elseif ($this->isManagedHookFile($hookPath)) {
                $statuses[$hookName] = 'installed';
            } else {
                $statuses[$hookName] = 'custom_only';
            }
        }

        return $statuses;
    }

    private function isManagedHookFile(string $hookPath): bool
    {
        $contents = file_get_contents($hookPath);

        return is_string($contents) && str_contains($contents, self::MANAGED_MARKER);
    }

    private function buildRelayScript(
        string $hookName,
        string $phpBinary,
        string $artisanPath,
        string $repositoryPath,
    ): string {
        $escapedPhp = $this->quoteForPosixShell($this->toPosixPath($phpBinary));
        $escapedArtisan = $this->quoteForPosixShell($this->toPosixPath($artisanPath));
        $escapedRepo = $this->quoteForPosixShell($this->toPosixPath($repositoryPath));
        $escapedHook = $this->quoteForPosixShell($hookName);
        $backupSuffix = self::BACKUP_SUFFIX;
        $marker = self::MANAGED_MARKER;

        $envExports = $this->buildDesktopEnvironmentPrefix();

        return <<<SH
#!/bin/sh
{$marker}
# Managed by Git Memory. Removing via `php artisan git-memory:hooks-remove` restores any previous hook.

HOOK_SELF="\$0"
ORIG_HOOK="\${HOOK_SELF}{$backupSuffix}"
ORIG_STATUS=0

if [ -x "\$ORIG_HOOK" ]; then
    "\$ORIG_HOOK" "\$@"
    ORIG_STATUS=\$?
elif [ -f "\$ORIG_HOOK" ]; then
    sh "\$ORIG_HOOK" "\$@"
    ORIG_STATUS=\$?
fi

{$envExports}{$escapedPhp} {$escapedArtisan} git-memory:hook-ingest --hook={$escapedHook} --repo={$escapedRepo} -- "\$@" >/dev/null 2>&1 || true

exit \$ORIG_STATUS

SH;
    }

    private function buildDesktopEnvironmentPrefix(): string
    {
        if (! (bool) config('nativephp-internal.running', false)) {
            return '';
        }

        $parts = ['NATIVEPHP_RUNNING=true'];
        $dbPath = config('nativephp-internal.database_path');
        $storagePath = config('nativephp-internal.storage_path');

        if (is_string($dbPath) && trim($dbPath) !== '') {
            $parts[] = 'NATIVEPHP_DATABASE_PATH='.$this->quoteForPosixShell($this->toPosixPath($dbPath));
        }

        if (is_string($storagePath) && trim($storagePath) !== '') {
            $parts[] = 'NATIVEPHP_STORAGE_PATH='.$this->quoteForPosixShell($this->toPosixPath($storagePath));
        }

        return implode(' ', $parts).' ';
    }

    private function quoteForPosixShell(string $value): string
    {
        return "'".str_replace("'", "'\"'\"'", $value)."'";
    }

    private function toPosixPath(string $path): string
    {
        return str_replace('\\', '/', $path);
    }

    private function resolvePhpBinary(?string $explicitPhpBinary): string
    {
        if ($explicitPhpBinary !== null && trim($explicitPhpBinary) !== '') {
            return $explicitPhpBinary;
        }

        $configured = config('git-memory.hooks.php_binary', PHP_BINARY);

        return is_string($configured) && trim($configured) !== '' ? $configured : PHP_BINARY;
    }

    /**
     * @return list<string>
     */
    private function managedHookNames(): array
    {
        $configured = config('git-memory.hooks.managed_hooks', self::DEFAULT_HOOKS);

        if (! is_array($configured)) {
            return self::DEFAULT_HOOKS;
        }

        $names = array_values(array_filter($configured, static fn (mixed $name): bool => is_string($name) && trim($name) !== ''));

        return $names !== [] ? $names : self::DEFAULT_HOOKS;
    }
}
