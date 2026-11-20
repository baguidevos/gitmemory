<?php

declare(strict_types=1);

namespace Tests\Support;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Symfony\Component\Process\Process;

final class TemporaryGitRepository
{
    /** @var list<string> */
    private array $pathsToCleanup = [];

    public readonly string $path;

    private function __construct(string $path)
    {
        $this->path = $path;
        $this->pathsToCleanup[] = $path;
    }

    public static function create(string $initialBranch = 'main', ?string $parentDirectory = null): self
    {
        $baseDirectory = $parentDirectory ?? sys_get_temp_dir();
        $repositoryPath = $baseDirectory.DIRECTORY_SEPARATOR.'git-memory-test-'.bin2hex(random_bytes(6));

        if (! mkdir($repositoryPath, 0777, true) && ! is_dir($repositoryPath)) {
            throw new RuntimeException(sprintf('Unable to create temporary repository directory: %s', $repositoryPath));
        }

        $resolvedPath = realpath($repositoryPath) ?: $repositoryPath;
        $repository = new self($resolvedPath);

        $repository->runGit(['init', '-b', $initialBranch]);
        $repository->runGit(['config', 'user.name', 'Git Memory Test']);
        $repository->runGit(['config', 'user.email', 'test@git-memory.local']);

        return $repository;
    }

    public static function createEmptyDirectory(?string $parentDirectory = null): string
    {
        $baseDirectory = $parentDirectory ?? sys_get_temp_dir();
        $directoryPath = $baseDirectory.DIRECTORY_SEPARATOR.'git-memory-dir-'.bin2hex(random_bytes(6));

        if (! mkdir($directoryPath, 0777, true) && ! is_dir($directoryPath)) {
            throw new RuntimeException(sprintf('Unable to create temporary directory: %s', $directoryPath));
        }

        return realpath($directoryPath) ?: $directoryPath;
    }

    public function commitFile(string $relativePath, string $content, string $message): string
    {
        $fullPath = $this->path.DIRECTORY_SEPARATOR.$relativePath;
        $directory = dirname($fullPath);

        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        file_put_contents($fullPath, $content);
        $this->runGit(['add', $relativePath]);
        $this->runGit(['commit', '-m', $message]);

        return trim($this->runGit(['rev-parse', 'HEAD']));
    }

    public function writeFile(string $relativePath, string $content): void
    {
        $fullPath = $this->path.DIRECTORY_SEPARATOR.$relativePath;
        $directory = dirname($fullPath);

        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        file_put_contents($fullPath, $content);
    }

    public function createBranch(string $name, bool $checkout = true): void
    {
        if ($checkout) {
            $this->runGit(['checkout', '-b', $name]);

            return;
        }

        $this->runGit(['branch', $name]);
    }

    public function checkout(string $branch): void
    {
        $this->runGit(['checkout', $branch]);
    }

    public function merge(string $branch): void
    {
        $this->runGit(['merge', '--no-ff', $branch, '-m', 'Merge '.$branch]);
    }

    public function deleteBranch(string $branch): void
    {
        $this->runGit(['branch', '-D', $branch]);
    }

    public function addWorktree(string $branchName, ?string $targetDirectory = null): string
    {
        $worktreePath = $targetDirectory
            ?? (sys_get_temp_dir().DIRECTORY_SEPARATOR.'git-memory-wt-'.bin2hex(random_bytes(6)));

        $this->runGit(['worktree', 'add', '-b', $branchName, $worktreePath]);

        $resolvedWorktreePath = realpath($worktreePath) ?: $worktreePath;
        $this->pathsToCleanup[] = $resolvedWorktreePath;

        return $resolvedWorktreePath;
    }

    public function addRemote(string $name, string $url): void
    {
        $this->runGit(['remote', 'add', $name, $url]);
    }

    /**
     * @param  list<string>  $arguments
     */
    public function runGit(array $arguments): string
    {
        $gitProcess = new Process(['git', ...$arguments], $this->path, timeout: 15);
        $gitProcess->run();

        if (! $gitProcess->isSuccessful()) {
            throw new RuntimeException(sprintf(
                'Git test helper command failed (%s): %s',
                implode(' ', $arguments),
                $gitProcess->getErrorOutput(),
            ));
        }

        return $gitProcess->getOutput();
    }

    public function cleanup(): void
    {
        foreach (array_reverse($this->pathsToCleanup) as $directoryPath) {
            self::removeDirectory($directoryPath);
        }
    }

    public static function removeDirectory(string $directoryPath): void
    {
        if (! is_dir($directoryPath)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directoryPath, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $fileInfo) {
            if (! $fileInfo instanceof SplFileInfo) {
                continue;
            }

            $entryPath = $fileInfo->getPathname();
            @chmod($entryPath, 0777);

            if ($fileInfo->isDir()) {
                @rmdir($entryPath);
            } else {
                @unlink($entryPath);
            }
        }

        @chmod($directoryPath, 0777);
        @rmdir($directoryPath);
    }
}
