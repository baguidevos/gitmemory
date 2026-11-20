<?php

declare(strict_types=1);

namespace App\Infrastructure\Git\Clients;

use App\Infrastructure\Filesystem\PathNormalizer;
use App\Infrastructure\Git\Contracts\GitClientInterface;
use App\Infrastructure\Git\DTOs\GitBranchRecord;
use App\Infrastructure\Git\DTOs\GitCommitRecord;
use App\Infrastructure\Git\DTOs\GitStatusRecord;
use App\Infrastructure\Git\DTOs\GitWorktreeRecord;
use App\Infrastructure\Git\Enums\GitErrorCode;
use App\Infrastructure\Git\Exceptions\GitException;
use Carbon\CarbonImmutable;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

final class NativeGitClient implements GitClientInterface
{
    private const string FIELD_SEPARATOR = "\x1f";

    private const string RECORD_SEPARATOR = "\x1e";

    public function __construct(
        private readonly string $binary = 'git',
        private readonly int $timeoutSeconds = 15,
    ) {}

    public function isRepository(string $path): bool
    {
        if (trim($path) === '' || str_contains($path, "\0") || ! is_dir($path)) {
            return false;
        }

        $gitProcess = $this->execute($path, ['rev-parse', '--is-inside-work-tree']);

        return $gitProcess->isSuccessful() && trim($gitProcess->getOutput()) === 'true';
    }

    public function getRepositoryRoot(string $path): string
    {
        $resolvedPath = $this->ensureRepositoryDirectory($path);
        $output = $this->executeOrFail($resolvedPath, ['rev-parse', '--show-toplevel']);

        return PathNormalizer::resolveExistingDirectory(trim($output));
    }

    public function getGitDirectory(string $path): string
    {
        $resolvedPath = $this->ensureRepositoryDirectory($path);
        $output = $this->executeOrFail($resolvedPath, ['rev-parse', '--path-format=absolute', '--git-common-dir']);

        return PathNormalizer::resolveExistingDirectory(trim($output));
    }

    public function getHooksDirectory(string $path): string
    {
        $resolvedPath = $this->ensureRepositoryDirectory($path);
        $output = $this->executeOrFail($resolvedPath, ['rev-parse', '--path-format=absolute', '--git-path', 'hooks']);
        $hooksPath = trim($output);

        if (! is_dir($hooksPath)) {
            mkdir($hooksPath, 0775, true);
        }

        return PathNormalizer::resolveExistingDirectory($hooksPath);
    }

    public function getDefaultBranch(string $path): ?string
    {
        $resolvedPath = $this->ensureRepositoryDirectory($path);

        $remoteHeadProcess = $this->execute($resolvedPath, ['symbolic-ref', '--quiet', '--short', 'refs/remotes/origin/HEAD']);

        if ($remoteHeadProcess->isSuccessful()) {
            $remoteHead = trim($remoteHeadProcess->getOutput());

            return str_starts_with($remoteHead, 'origin/')
                ? substr($remoteHead, strlen('origin/'))
                : $remoteHead;
        }

        foreach (['main', 'master'] as $candidateBranch) {
            $verifyProcess = $this->execute($resolvedPath, ['show-ref', '--verify', '--quiet', 'refs/heads/'.$candidateBranch]);

            if ($verifyProcess->isSuccessful()) {
                return $candidateBranch;
            }
        }

        return $this->getCurrentBranch($resolvedPath);
    }

    public function getRemoteUrl(string $path, string $remote = 'origin'): ?string
    {
        $resolvedPath = $this->ensureRepositoryDirectory($path);
        $this->assertSafeReference($remote);

        $remoteProcess = $this->execute($resolvedPath, ['remote', 'get-url', '--', $remote]);

        if (! $remoteProcess->isSuccessful()) {
            return null;
        }

        $remoteUrl = trim($remoteProcess->getOutput());

        return $remoteUrl !== '' ? $remoteUrl : null;
    }

    public function getCurrentBranch(string $path): ?string
    {
        $resolvedPath = $this->ensureRepositoryDirectory($path);
        $branchProcess = $this->execute($resolvedPath, ['symbolic-ref', '--quiet', '--short', 'HEAD']);

        if (! $branchProcess->isSuccessful()) {
            return null;
        }

        $branchName = trim($branchProcess->getOutput());

        return $branchName !== '' ? $branchName : null;
    }

    /**
     * @return list<GitBranchRecord>
     */
    public function getBranches(string $path, bool $includeRemote = false): array
    {
        $resolvedPath = $this->ensureRepositoryDirectory($path);
        $defaultBranch = $this->getDefaultBranch($resolvedPath);
        $mergedBranchNames = $this->readMergedBranchNames($resolvedPath, $defaultBranch);

        $format = '%(refname)%1f%(refname:short)%1f%(objectname)%1f%(committerdate:iso-strict)%1f%(HEAD)%1f%(symref)';
        $refNamespaces = ['refs/heads'];

        if ($includeRemote) {
            $refNamespaces[] = 'refs/remotes';
        }

        $output = $this->executeOrFail($resolvedPath, ['for-each-ref', '--format='.$format, ...$refNamespaces]);

        $branches = [];

        foreach ($this->splitLines($output) as $line) {
            $columns = explode(self::FIELD_SEPARATOR, $line);

            if (count($columns) < 6) {
                continue;
            }

            [$fullRef, $name, $headCommit, $committedAtRaw, $headMarker, $symref] = $columns;
            $isRemote = str_starts_with($fullRef, 'refs/remotes/');

            if ($isRemote && ($symref !== '' || str_ends_with($name, '/HEAD'))) {
                continue;
            }

            $isMerged = ! $isRemote
                && $defaultBranch !== null
                && $name !== $defaultBranch
                && in_array($name, $mergedBranchNames, true);

            $branches[] = new GitBranchRecord(
                name: $name,
                headCommit: $headCommit !== '' ? $headCommit : null,
                isRemote: $isRemote,
                isMerged: $isMerged,
                isCurrent: ! $isRemote && trim($headMarker) === '*',
                lastCommitAt: $committedAtRaw !== '' ? CarbonImmutable::parse($committedAtRaw) : null,
            );
        }

        return $branches;
    }

    /**
     * @return list<GitCommitRecord>
     */
    public function getCommits(string $path, ?string $branch = null, int $limit = 50): array
    {
        $resolvedPath = $this->ensureRepositoryDirectory($path);

        if ($limit < 1) {
            return [];
        }

        $arguments = [
            'log',
            '-n',
            (string) $limit,
            '--format=%H%x1f%h%x1f%an%x1f%ae%x1f%cI%x1f%B%x1e',
        ];

        if ($branch !== null) {
            $this->assertSafeReference($branch);
            $arguments[] = $branch;
        }

        $arguments[] = '--';

        $logProcess = $this->execute($resolvedPath, $arguments);

        if (! $logProcess->isSuccessful()) {
            $errorOutput = $logProcess->getErrorOutput();

            if (str_contains($errorOutput, 'does not have any commits yet')) {
                return [];
            }

            throw new GitException(
                errorCode: GitErrorCode::CommandFailed,
                message: sprintf('Failed to read commits: %s', trim($errorOutput)),
                context: ['path' => $resolvedPath, 'branch' => $branch],
            );
        }

        $commits = [];
        $rawRecords = explode(self::RECORD_SEPARATOR, $logProcess->getOutput());

        foreach ($rawRecords as $rawRecord) {
            $trimmedRecord = trim($rawRecord);

            if ($trimmedRecord === '') {
                continue;
            }

            $columns = explode(self::FIELD_SEPARATOR, $trimmedRecord, 6);

            if (count($columns) < 6) {
                continue;
            }

            [$hash, $shortHash, $authorName, $authorEmail, $committedAtRaw, $message] = $columns;

            $commits[] = new GitCommitRecord(
                hash: $hash,
                shortHash: $shortHash,
                message: trim($message),
                authorName: $authorName !== '' ? $authorName : null,
                authorEmail: $authorEmail !== '' ? $authorEmail : null,
                committedAt: CarbonImmutable::parse($committedAtRaw),
            );
        }

        return $commits;
    }

    public function getStatus(string $path): GitStatusRecord
    {
        $resolvedPath = $this->ensureRepositoryDirectory($path);
        $currentBranch = $this->getCurrentBranch($resolvedPath);
        $output = $this->executeOrFail($resolvedPath, ['status', '--porcelain=v1']);

        $stagedFiles = [];
        $unstagedFiles = [];
        $untrackedFiles = [];

        foreach ($this->splitLines($output) as $line) {
            if (strlen($line) < 4) {
                continue;
            }

            $indexStatus = $line[0];
            $worktreeStatus = $line[1];
            $filePath = trim(substr($line, 3));

            if ($indexStatus === '?' && $worktreeStatus === '?') {
                $untrackedFiles[] = $filePath;

                continue;
            }

            if ($indexStatus !== ' ') {
                $stagedFiles[] = $filePath;
            }

            if ($worktreeStatus !== ' ') {
                $unstagedFiles[] = $filePath;
            }
        }

        $isClean = $stagedFiles === [] && $unstagedFiles === [] && $untrackedFiles === [];

        return new GitStatusRecord(
            currentBranch: $currentBranch,
            isClean: $isClean,
            stagedFiles: $stagedFiles,
            unstagedFiles: $unstagedFiles,
            untrackedFiles: $untrackedFiles,
        );
    }

    /**
     * @return list<GitWorktreeRecord>
     */
    public function getWorktrees(string $path): array
    {
        $resolvedPath = $this->ensureRepositoryDirectory($path);
        $output = $this->executeOrFail($resolvedPath, ['worktree', 'list', '--porcelain']);

        $blocks = preg_split('/\R\R+/', trim($output)) ?: [];
        $worktrees = [];

        foreach ($blocks as $index => $block) {
            $parsedWorktree = $this->parseWorktreeBlock($block, $index === 0);

            if ($parsedWorktree !== null) {
                $worktrees[] = $parsedWorktree;
            }
        }

        return $worktrees;
    }

    public function getDiff(string $path, string $from, string $to): string
    {
        $resolvedPath = $this->ensureRepositoryDirectory($path);
        $this->assertSafeReference($from);
        $this->assertSafeReference($to);

        return $this->executeOrFail($resolvedPath, ['diff', $from, $to, '--']);
    }

    /**
     * @return list<string>
     */
    private function readMergedBranchNames(string $resolvedPath, ?string $targetBranch): array
    {
        if ($targetBranch === null) {
            return [];
        }

        $mergedProcess = $this->execute($resolvedPath, ['branch', '--merged', $targetBranch, '--format=%(refname:short)']);

        if (! $mergedProcess->isSuccessful()) {
            return [];
        }

        return $this->splitLines($mergedProcess->getOutput());
    }

    private function parseWorktreeBlock(string $block, bool $isPrimary): ?GitWorktreeRecord
    {
        $worktreePath = null;
        $headCommit = null;
        $branchName = null;
        $isDetached = false;

        foreach ($this->splitLines($block) as $line) {
            if (str_starts_with($line, 'worktree ')) {
                $worktreePath = trim(substr($line, strlen('worktree ')));
            } elseif (str_starts_with($line, 'HEAD ')) {
                $headCommit = trim(substr($line, strlen('HEAD ')));
            } elseif (str_starts_with($line, 'branch ')) {
                $rawRef = trim(substr($line, strlen('branch ')));
                $branchName = str_starts_with($rawRef, 'refs/heads/')
                    ? substr($rawRef, strlen('refs/heads/'))
                    : $rawRef;
            } elseif ($line === 'detached') {
                $isDetached = true;
            }
        }

        if ($worktreePath === null) {
            return null;
        }

        $resolvedWorktreePath = is_dir($worktreePath)
            ? PathNormalizer::resolveExistingDirectory($worktreePath)
            : $worktreePath;

        return new GitWorktreeRecord(
            path: $resolvedWorktreePath,
            normalizedPath: PathNormalizer::normalize($resolvedWorktreePath),
            headCommit: $headCommit,
            branchName: $branchName,
            isPrimary: $isPrimary,
            isDetached: $isDetached,
        );
    }

    private function ensureRepositoryDirectory(string $path): string
    {
        $resolvedPath = PathNormalizer::resolveExistingDirectory($path);

        if (! $this->isRepository($resolvedPath)) {
            throw GitException::notARepository($resolvedPath);
        }

        return $resolvedPath;
    }

    private function assertSafeReference(string $reference): void
    {
        $trimmed = trim($reference);

        if (
            $trimmed === ''
            || str_starts_with($trimmed, '-')
            || str_contains($trimmed, "\0")
            || preg_match('/\s/', $trimmed) === 1
        ) {
            throw GitException::invalidReference($reference);
        }
    }

    /**
     * @param  list<string>  $arguments
     */
    private function executeOrFail(string $workingDirectory, array $arguments): string
    {
        $gitProcess = $this->execute($workingDirectory, $arguments);

        if (! $gitProcess->isSuccessful()) {
            throw new GitException(
                errorCode: GitErrorCode::CommandFailed,
                message: sprintf('Git command failed (%s): %s', $arguments[0] ?? 'git', trim($gitProcess->getErrorOutput())),
                context: [
                    'path' => $workingDirectory,
                    'exit_code' => $gitProcess->getExitCode(),
                ],
            );
        }

        return $gitProcess->getOutput();
    }

    /**
     * @param  list<string>  $arguments
     */
    private function execute(string $workingDirectory, array $arguments): Process
    {
        $commandProcess = new Process(
            command: [$this->binary, ...$arguments],
            cwd: $workingDirectory,
            timeout: $this->timeoutSeconds,
        );

        try {
            $commandProcess->run();
        } catch (ProcessTimedOutException $exception) {
            throw new GitException(
                errorCode: GitErrorCode::CommandTimeout,
                message: sprintf('Git command timed out after %d seconds.', $this->timeoutSeconds),
                context: ['path' => $workingDirectory],
                previous: $exception,
            );
        }

        return $commandProcess;
    }

    /**
     * @return list<string>
     */
    private function splitLines(string $output): array
    {
        $lines = preg_split('/\R/', $output) ?: [];

        return array_values(array_filter($lines, static fn (string $line): bool => $line !== ''));
    }
}
