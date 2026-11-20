<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\Projects\Services\ProjectDiscoveryService;
use App\Infrastructure\Git\Exceptions\GitException;
use Illuminate\Console\Command;

final class GitMemoryDiscoverCommand extends Command
{
    protected $signature = 'git-memory:discover
        {path : Local directory or Git repository path to scan}
        {--project= : Optional project name (defaults to directory basename)}
        {--depth= : Maximum directory scan depth}';

    protected $description = 'Discover local Git repositories, branches, and worktrees for a project.';

    public function handle(ProjectDiscoveryService $projectDiscoveryService): int
    {
        $pathArgument = $this->argument('path');

        if (trim($pathArgument) === '') {
            $this->error('A valid directory path is required.');

            return self::FAILURE;
        }

        $projectOption = $this->option('project');
        $projectName = is_string($projectOption) && trim($projectOption) !== '' ? $projectOption : null;

        $depthOption = $this->option('depth');
        $maxDepth = is_numeric($depthOption) ? (int) $depthOption : null;

        try {
            $report = $projectDiscoveryService->discover(
                rootPath: $pathArgument,
                projectName: $projectName,
                maxDepth: $maxDepth,
            );
        } catch (GitException $exception) {
            $this->error(sprintf('[%s] %s', $exception->errorCode->value, $exception->getMessage()));

            return self::FAILURE;
        }

        $projectState = $report->projectWasCreated ? 'created' : 'existing';
        $this->info(sprintf('Project "%s" (%s) — %s', $report->project->name, $report->project->slug, $projectState));

        if ($report->branchReports === []) {
            $this->warn('No Git repositories found in the specified path.');

            return self::SUCCESS;
        }

        $rows = [];

        foreach ($report->branchReports as $branchReport) {
            $rows[] = [
                $branchReport->repository->name,
                $branchReport->repository->default_branch ?? '-',
                (string) $branchReport->branchesCreated,
                (string) $branchReport->branchesUpdated,
                (string) $branchReport->branchesReactivated,
                (string) $branchReport->branchesMarkedDeleted,
                (string) $branchReport->worktreesSynced,
            ];
        }

        $this->table(
            ['Repository', 'Default Branch', 'Created', 'Updated', 'Reactivated', 'Deleted', 'Worktrees'],
            $rows,
        );

        return self::SUCCESS;
    }
}
