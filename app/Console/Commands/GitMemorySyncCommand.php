<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\Synchronization\Services\RepositorySyncService;
use App\Domain\Repositories\Models\Repository;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

final class GitMemorySyncCommand extends Command
{
    protected $signature = 'git-memory:sync
        {repository? : Repository UUID or name}
        {--all : Synchronize all registered repositories}
        {--force : Force full synchronization including remote branches}';

    protected $description = 'Synchronize Git branches, worktrees, and commits for registered repositories.';

    public function handle(RepositorySyncService $syncService): int
    {
        $repositories = $this->resolveRepositories();

        if ($repositories->isEmpty()) {
            $this->warn('No matching repositories found to synchronize.');

            return self::SUCCESS;
        }

        $includeRemote = (bool) $this->option('force')
            || (bool) config('git-memory.discovery.include_remote_branches', false);

        $rows = [];
        $hasFailure = false;

        foreach ($repositories as $repository) {
            $report = $syncService->syncFull($repository, includeRemoteBranches: $includeRemote);

            if (! $report->wasAvailable) {
                $hasFailure = true;
            }

            $commitsCreated = array_sum(array_map(
                static fn ($commitReport): int => $commitReport->commitsCreated,
                $report->commitReports,
            ));

            $branchReport = $report->branchReport;

            $rows[] = [
                $repository->name,
                $report->wasSkippedDueToLock ? 'locked' : ($report->wasAvailable ? 'ok' : 'unavailable'),
                (string) ($branchReport !== null ? $branchReport->branchesCreated : 0),
                (string) ($branchReport !== null ? $branchReport->branchesUpdated : 0),
                (string) ($branchReport !== null ? $branchReport->worktreesSynced : 0),
                (string) $commitsCreated,
            ];
        }

        $this->table(
            ['Repository', 'Status', 'Branches +', 'Branches ~', 'Worktrees', 'Commits +'],
            $rows,
        );

        return $hasFailure ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return Collection<int, Repository>
     */
    private function resolveRepositories(): Collection
    {
        $identifier = $this->argument('repository');

        if (is_string($identifier) && trim($identifier) !== '') {
            $needle = trim($identifier);

            return Repository::query()
                ->where('id', $needle)
                ->orWhere('name', $needle)
                ->get();
        }

        if ((bool) $this->option('all') || $identifier === null) {
            return Repository::query()->get();
        }

        return new Collection;
    }
}
