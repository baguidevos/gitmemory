<?php

declare(strict_types=1);

namespace App\Infrastructure\Desktop;

use Symfony\Component\Process\Process;

final class BinaryPathResolver
{
    /**
     * @return array{available: bool, path: ?string, version: ?string, error: ?string}
     */
    public function resolveGit(?string $configuredBinary = null): array
    {
        $candidates = $this->buildCandidates(
            configured: $configuredBinary ?? (is_string(config('git-memory.git.binary')) ? config('git-memory.git.binary') : 'git'),
            commandName: 'git',
            windowsFallbacks: $this->windowsGitCandidates(),
        );

        return $this->probeCandidates($candidates, ['--version']);
    }

    /**
     * @return array{available: bool, path: ?string, version: ?string, error: ?string}
     */
    public function resolveNode(?string $configuredBinary = null): array
    {
        $candidates = $this->buildCandidates(
            configured: $configuredBinary ?? (is_string(config('git-memory.watcher.node_binary')) ? config('git-memory.watcher.node_binary') : 'node'),
            commandName: 'node',
            windowsFallbacks: $this->windowsNodeCandidates(),
        );

        return $this->probeCandidates($candidates, ['--version']);
    }

    public function resolveGitExecutable(?string $configuredBinary = null): string
    {
        $resolved = $this->resolveGit($configuredBinary);

        if ($resolved['available'] && $resolved['path'] !== null) {
            return $resolved['path'];
        }

        return $configuredBinary ?? (is_string(config('git-memory.git.binary')) ? config('git-memory.git.binary') : 'git');
    }

    public function resolveNodeExecutable(?string $configuredBinary = null): string
    {
        $resolved = $this->resolveNode($configuredBinary);

        if ($resolved['available'] && $resolved['path'] !== null) {
            return $resolved['path'];
        }

        return $configuredBinary ?? (is_string(config('git-memory.watcher.node_binary')) ? config('git-memory.watcher.node_binary') : 'node');
    }

    /**
     * @param  list<string>  $windowsFallbacks
     * @return list<string>
     */
    private function buildCandidates(string $configured, string $commandName, array $windowsFallbacks): array
    {
        $candidates = [];

        $trimmed = trim($configured);

        if ($trimmed !== '') {
            $candidates[] = $trimmed;
        }

        $fromPath = $this->locateInSystemPath($commandName);

        if ($fromPath !== null) {
            $candidates[] = $fromPath;
        }

        if (PHP_OS_FAMILY === 'Windows') {
            foreach ($windowsFallbacks as $fallback) {
                if (is_file($fallback)) {
                    $candidates[] = $fallback;
                }
            }
        }

        return array_values(array_unique($candidates));
    }

    /**
     * @param  list<string>  $candidates
     * @param  list<string>  $versionArgs
     * @return array{available: bool, path: ?string, version: ?string, error: ?string}
     */
    private function probeCandidates(array $candidates, array $versionArgs): array
    {
        foreach ($candidates as $candidate) {
            $process = new Process(array_merge([$candidate], $versionArgs), timeout: 5);
            $process->run();

            if ($process->isSuccessful()) {
                $output = trim($process->getOutput());

                return [
                    'available' => true,
                    'path' => $candidate,
                    'version' => $output !== '' ? $output : 'unknown',
                    'error' => null,
                ];
            }
        }

        return [
            'available' => false,
            'path' => null,
            'version' => null,
            'error' => 'Exécutable introuvable dans le PATH ou les emplacements standards.',
        ];
    }

    private function locateInSystemPath(string $commandName): ?string
    {
        $locator = PHP_OS_FAMILY === 'Windows' ? ['where', $commandName] : ['which', $commandName];
        $probe = new Process($locator, timeout: 3);
        $probe->run();

        if (! $probe->isSuccessful()) {
            return null;
        }

        $lines = preg_split('/\r\n|\r|\n/', trim($probe->getOutput())) ?: [];
        $first = isset($lines[0]) ? trim($lines[0]) : '';

        return $first !== '' ? $first : null;
    }

    /**
     * @return list<string>
     */
    private function windowsGitCandidates(): array
    {
        $localAppData = getenv('LOCALAPPDATA') ?: '';
        $candidates = [
            'C:\\Program Files\\Git\\cmd\\git.exe',
            'C:\\Program Files\\Git\\bin\\git.exe',
            'C:\\Program Files (x86)\\Git\\cmd\\git.exe',
        ];

        if ($localAppData !== '') {
            $candidates[] = rtrim($localAppData, '\\').'\\Programs\\Git\\cmd\\git.exe';
        }

        return $candidates;
    }

    /**
     * @return list<string>
     */
    private function windowsNodeCandidates(): array
    {
        $localAppData = getenv('LOCALAPPDATA') ?: '';
        $candidates = [
            'C:\\Program Files\\nodejs\\node.exe',
            'C:\\Program Files (x86)\\nodejs\\node.exe',
        ];

        if ($localAppData !== '') {
            $candidates[] = rtrim($localAppData, '\\').'\\Programs\\nodejs\\node.exe';
        }

        return $candidates;
    }
}
