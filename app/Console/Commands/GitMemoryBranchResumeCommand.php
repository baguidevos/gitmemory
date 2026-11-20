<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\Sessions\Actions\PrepareBranchResume;
use App\Domain\Branches\Models\Branch;
use App\Domain\Worktrees\Models\Worktree;
use Illuminate\Console\Command;

final class GitMemoryBranchResumeCommand extends Command
{
    protected $signature = 'git-memory:branch:resume
        {branch : Branch UUID or name}
        {--worktree= : Optional worktree UUID}
        {--json : Output the structured resume context as JSON}';

    protected $description = 'Prepare a structured development resume context for a branch.';

    public function handle(PrepareBranchResume $prepareBranchResume): int
    {
        $branchIdentifier = trim($this->argument('branch'));

        $branch = Branch::query()
            ->where('id', $branchIdentifier)
            ->orWhere('name', $branchIdentifier)
            ->first();

        if ($branch === null) {
            $this->error(sprintf('Branch "%s" was not found.', $branchIdentifier));

            return self::FAILURE;
        }

        $worktreeOption = $this->option('worktree');
        $worktree = is_string($worktreeOption) && trim($worktreeOption) !== ''
            ? Worktree::query()->where('repository_id', $branch->repository_id)->find(trim($worktreeOption))
            : null;

        $context = $prepareBranchResume->execute($branch, $worktree);

        if ((bool) $this->option('json')) {
            $this->line(json_encode($context, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        }

        $this->info(sprintf(
            'Resume context — %s / %s (%s)',
            $context->project['name'] ?? 'Unknown project',
            $context->repository['name'] ?? 'Unknown repository',
            $context->branch['name'] ?? $branch->name,
        ));

        $this->table(
            ['Field', 'Value'],
            [
                ['Status', (string) ($context->branch['status'] ?? '-')],
                ['Open Tasks', (string) count($context->openTasks)],
                ['Recent Notes', (string) count($context->recentNotes)],
                ['Recent Commits', (string) count($context->recentCommits)],
                ['Recent Git Events', (string) count($context->recentGitEvents)],
                ['Last Session', $context->lastSession !== null ? (string) ($context->lastSession['status'] ?? '-') : 'none'],
                ['Next Action', $context->nextAction ?? 'None defined'],
            ],
        );

        return self::SUCCESS;
    }
}
