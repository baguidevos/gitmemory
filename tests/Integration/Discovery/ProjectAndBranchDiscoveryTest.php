<?php

declare(strict_types=1);

use App\Application\Branches\Services\BranchDiscoveryService;
use App\Application\Projects\Services\ProjectDiscoveryService;
use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
use App\Domain\Projects\Models\Project;
use App\Domain\Repositories\Models\Repository;
use App\Domain\Worktrees\Models\Worktree;
use App\Infrastructure\Git\Exceptions\GitException;
use Tests\Support\TemporaryGitRepository;

it('discovers a multi-repository workspace without duplicating secondary worktrees', function (): void {
    $workspaceDirectory = TemporaryGitRepository::createEmptyDirectory();
    $backendRepo = TemporaryGitRepository::create('main', $workspaceDirectory);
    $mobileRepo = TemporaryGitRepository::create('main', $workspaceDirectory);

    try {
        $backendRepo->commitFile('README.md', "# Backend\n", 'Init backend');
        $backendRepo->createBranch('feature/billing');
        $backendRepo->commitFile('billing.php', "<?php\n", 'Add billing');
        $backendRepo->checkout('main');

        // Place a secondary worktree directly inside the scanned workspace
        $secondaryWorktreePath = $workspaceDirectory.DIRECTORY_SEPARATOR.'backend-hotfix-wt';
        $backendRepo->addWorktree('hotfix/urgent', $secondaryWorktreePath);

        $mobileRepo->commitFile('README.md', "# Mobile\n", 'Init mobile');

        $discoveryService = app(ProjectDiscoveryService::class);
        $firstReport = $discoveryService->discover($workspaceDirectory, projectName: 'Hubs Africa');

        expect($firstReport->projectWasCreated)->toBeTrue()
            ->and($firstReport->repositoriesCreated)->toBe(2)
            ->and($firstReport->repositoriesUpdated)->toBe(0)
            ->and(Project::query()->count())->toBe(1)
            ->and(Repository::query()->count())->toBe(2)
            ->and(Worktree::query()->count())->toBe(3);

        // Re-running discovery must be idempotent
        $secondReport = $discoveryService->discover($workspaceDirectory, projectName: 'Hubs Africa');

        expect($secondReport->projectWasCreated)->toBeFalse()
            ->and($secondReport->repositoriesCreated)->toBe(0)
            ->and($secondReport->repositoriesUpdated)->toBe(2)
            ->and(Repository::query()->count())->toBe(2)
            ->and(Worktree::query()->count())->toBe(3);
    } finally {
        $backendRepo->cleanup();
        $mobileRepo->cleanup();
        TemporaryGitRepository::removeDirectory($workspaceDirectory);
    }
});

it('tracks deleted branches and reactivates them when recreated in git', function (): void {
    $temporaryRepo = TemporaryGitRepository::create('main');

    try {
        $temporaryRepo->commitFile('README.md', "# Demo\n", 'Init');
        $temporaryRepo->createBranch('feature/import');
        $temporaryRepo->commitFile('import.php', "<?php\n", 'Add import');
        $temporaryRepo->checkout('main');

        $projectDiscovery = app(ProjectDiscoveryService::class);
        $branchDiscovery = app(BranchDiscoveryService::class);

        $report = $projectDiscovery->discover($temporaryRepo->path, projectName: 'Demo Project');
        $repository = $report->branchReports[0]->repository;

        $branch = Branch::query()
            ->where('repository_id', $repository->id)
            ->where('name', 'feature/import')
            ->firstOrFail();

        $branch->forceFill(['purpose' => 'Import clients from Excel'])->save();

        // Delete branch in Git and re-sync
        $temporaryRepo->deleteBranch('feature/import');
        $afterDeleteReport = $branchDiscovery->discoverForRepository($repository);

        expect($afterDeleteReport->branchesMarkedDeleted)->toBe(1)
            ->and($branch->refresh()->isDeleted())->toBeTrue();

        // Recreate branch with the same name in Git and re-sync
        $temporaryRepo->createBranch('feature/import', checkout: false);
        $afterRecreateReport = $branchDiscovery->discoverForRepository($repository);

        expect($afterRecreateReport->branchesReactivated)->toBe(1)
            ->and($branch->refresh()->isDeleted())->toBeFalse()
            ->and($branch->purpose)->toBe('Import clients from Excel')
            ->and($branch->status)->toBe(BranchStatus::Detected);
    } finally {
        $temporaryRepo->cleanup();
    }
});

it('marks a repository unavailable when its local directory disappears', function (): void {
    $temporaryRepo = TemporaryGitRepository::create('main');
    $temporaryRepo->commitFile('README.md', "# Temp\n", 'Init');

    $projectDiscovery = app(ProjectDiscoveryService::class);
    $branchDiscovery = app(BranchDiscoveryService::class);

    $report = $projectDiscovery->discover($temporaryRepo->path);
    $repository = $report->branchReports[0]->repository;

    $temporaryRepo->cleanup();

    expect(fn () => $branchDiscovery->discoverForRepository($repository))
        ->toThrow(GitException::class);

    expect($repository->refresh()->is_available)->toBeFalse();
});
