<?php

declare(strict_types=1);

namespace App\Infrastructure\Filesystem;

use FilesystemIterator;
use SplFileInfo;
use UnexpectedValueException;

final class LocalDirectoryBrowser
{
    public function defaultRoot(): string
    {
        $candidates = [
            $_SERVER['USERPROFILE'] ?? null,
            $_SERVER['HOME'] ?? null,
            getenv('USERPROFILE') ?: null,
            getenv('HOME') ?: null,
            base_path(),
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '' && is_dir($candidate)) {
                $real = realpath($candidate);

                return $real !== false ? $real : $candidate;
            }
        }

        return base_path();
    }

    /**
     * @return array{
     *     current: string,
     *     parent: ?string,
     *     is_git_repo: bool,
     *     breadcrumbs: list<array{label: string, path: string}>,
     *     directories: list<array{name: string, path: string, is_git_repo: bool}>,
     *     drives: list<string>
     * }
     */
    public function listDirectory(string $path, ?string $filter = null): array
    {
        $resolved = realpath($path);
        $current = $resolved !== false && is_dir($resolved) ? $resolved : $this->defaultRoot();

        $parentDir = dirname($current);
        $parent = $parentDir !== $current ? $parentDir : null;
        $normalizedFilter = $filter !== null ? strtolower(trim($filter)) : '';

        $directories = [];

        try {
            $iterator = new FilesystemIterator($current, FilesystemIterator::SKIP_DOTS);

            foreach ($iterator as $entry) {
                if (! $entry instanceof SplFileInfo || ! $entry->isDir() || $entry->isLink()) {
                    continue;
                }

                $name = $entry->getFilename();

                if (str_starts_with($name, '.') || in_array($name, ['node_modules', 'vendor'], true)) {
                    continue;
                }

                if ($normalizedFilter !== '' && ! str_contains(strtolower($name), $normalizedFilter)) {
                    continue;
                }

                $entryPath = $entry->getPathname();
                $directories[] = [
                    'name' => $name,
                    'path' => $entryPath,
                    'is_git_repo' => $this->containsGitMarker($entryPath),
                ];
            }
        } catch (UnexpectedValueException) {
            // Unreadable directory: return empty listing without crashing UI.
        }

        usort(
            $directories,
            static fn (array $left, array $right): int => strcasecmp($left['name'], $right['name']),
        );

        return [
            'current' => $current,
            'parent' => $parent,
            'is_git_repo' => $this->containsGitMarker($current),
            'breadcrumbs' => $this->buildBreadcrumbs($current),
            'directories' => $directories,
            'drives' => $this->detectWindowsDrives(),
        ];
    }

    private function containsGitMarker(string $directory): bool
    {
        $gitPath = $directory.DIRECTORY_SEPARATOR.'.git';

        return is_dir($gitPath) || is_file($gitPath);
    }

    /**
     * @return list<array{label: string, path: string}>
     */
    private function buildBreadcrumbs(string $current): array
    {
        $normalized = str_replace('\\', '/', $current);
        $segments = [];

        if (preg_match('#^([A-Za-z]:)/(.*)$#', $normalized, $matches) === 1) {
            $drive = strtoupper($matches[1]);
            $accumulated = $drive.'\\';
            $segments[] = ['label' => $drive.'\\', 'path' => $accumulated];

            $rest = trim($matches[2], '/');

            if ($rest !== '') {
                foreach (explode('/', $rest) as $part) {
                    $accumulated = rtrim($accumulated, '\\').'\\'.$part;
                    $segments[] = ['label' => $part, 'path' => $accumulated];
                }
            }

            return $segments;
        }

        $accumulated = '/';
        $segments[] = ['label' => '/', 'path' => '/'];
        $rest = trim($normalized, '/');

        if ($rest !== '') {
            foreach (explode('/', $rest) as $part) {
                $accumulated = rtrim($accumulated, '/').'/'.$part;
                $segments[] = ['label' => $part, 'path' => $accumulated];
            }
        }

        return $segments;
    }

    /**
     * @return list<string>
     */
    private function detectWindowsDrives(): array
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return [];
        }

        $drives = [];

        foreach (range('C', 'Z') as $letter) {
            $root = $letter.':\\';

            if (is_dir($root)) {
                $drives[] = $root;
            }
        }

        return $drives;
    }
}
