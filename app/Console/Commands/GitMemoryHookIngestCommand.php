<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Infrastructure\Watcher\Sources\GitHookEventSource;
use Illuminate\Console\Command;

final class GitMemoryHookIngestCommand extends Command
{
    protected $signature = 'git-memory:hook-ingest
        {--hook= : Git hook name (post-checkout, post-commit, post-merge, post-rewrite)}
        {--repo= : Repository root path}
        {--worktree= : Optional active worktree path}
        {args?* : Original Git hook arguments}';

    protected $description = 'Ingest a Git hook notification into the Git Memory event collector.';

    public function handle(GitHookEventSource $hookEventSource): int
    {
        $hookName = $this->option('hook');
        $repoPath = $this->option('repo');
        $worktreeOption = $this->option('worktree');

        if (! is_string($hookName) || trim($hookName) === '' || ! is_string($repoPath) || trim($repoPath) === '') {
            return self::FAILURE;
        }

        $hookArgs = array_values($this->argument('args'));

        $worktreePath = is_string($worktreeOption) && trim($worktreeOption) !== '' ? $worktreeOption : null;

        $hookEventSource->ingestHook(
            hookName: $hookName,
            repositoryPath: $repoPath,
            hookArguments: $hookArgs,
            worktreePath: $worktreePath,
        );

        return self::SUCCESS;
    }
}
