<?php

declare(strict_types=1);

namespace App\Infrastructure\Git\Contracts;

use App\Infrastructure\Git\DTOs\GitBranchRecord;
use App\Infrastructure\Git\DTOs\GitCommitRecord;
use App\Infrastructure\Git\DTOs\GitStatusRecord;
use App\Infrastructure\Git\DTOs\GitWorktreeRecord;

interface GitClientInterface
{
    public function isRepository(string $path): bool;

    public function getRepositoryRoot(string $path): string;

    public function getGitDirectory(string $path): string;

    public function getHooksDirectory(string $path): string;

    public function getDefaultBranch(string $path): ?string;

    public function getRemoteUrl(string $path, string $remote = 'origin'): ?string;

    public function getCurrentBranch(string $path): ?string;

    /**
     * @return list<GitBranchRecord>
     */
    public function getBranches(string $path, bool $includeRemote = false): array;

    /**
     * @return list<GitCommitRecord>
     */
    public function getCommits(string $path, ?string $branch = null, int $limit = 50): array;

    public function getStatus(string $path): GitStatusRecord;

    /**
     * @return list<GitWorktreeRecord>
     */
    public function getWorktrees(string $path): array;

    public function getDiff(string $path, string $from, string $to): string;
}
