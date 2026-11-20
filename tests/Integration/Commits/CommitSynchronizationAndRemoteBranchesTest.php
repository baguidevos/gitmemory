<?php

declare(strict_types=1);

use App\Application\Commits\Services\CommitSynchronizationService;
use App\Application\Memory\Actions\CreateBranchMemory;
use App\Application\Memory\Services\BranchMemoryService;
use App\Application\Projects\Services\ProjectDiscoveryService;
use App\Domain\Branches\Models\Branch;
use App\Domain\Commits\Models\BranchCommit;
use App\Domain\Commits\Models\Commit;
use App\Infrastructure\Git\Clients\NativeGitClient;
use Tests\Support\TemporaryGitRepository;

it('synchronizes commits across multiple branches without duplicates and without altering branch memory', function (): void {
    $temporaryRepo = TemporaryGitRepository::create('main');

    try {
        $sharedCommitHash = $temporaryRepo->commitFile('README.md', "# Shared\n", 'Initial shared commit');

        $temporaryRepo->createBranch('feature/alpha');
        $alphaCommitHash = $temporaryRepo->commitFile('alpha.php', "<?php\n", 'Alpha work');

        $temporaryRepo->checkout('main');
        $mainSecondHash = $temporaryRepo->commitFile('main.php', "<?php\n", 'Main update');

        $projectReport = app(ProjectDiscoveryService::class)->discover($temporaryRepo->path, projectName: 'Sync Test');
        $repository = $projectReport->branchReports[0]->repository;

        $mainBranch = Branch::query()->where('repository_id', $repository->id)->where('name', 'main')->firstOrFail();
        $alphaBranch = Branch::query()->where('repository_id', $repository->id)->where('name', 'feature/alpha')->firstOrFail();

        app(CreateBranchMemory::class)->execute($alphaBranch, [
            'objective' => 'Mémoire humaine intacte',
        ]);

        $syncService = app(CommitSynchronizationService::class);
        $firstReports = $syncService->syncForRepository($repository);

        expect($firstReports)->toHaveCount(2)
            ->and(Commit::query()->where('repository_id', $repository->id)->count())->toBe(3)
            ->and(BranchCommit::query()->count())->toBe(4);

        $sharedCommit = Commit::query()->where('repository_id', $repository->id)->where('hash', $sharedCommitHash)->firstOrFail();
        expect($sharedCommit->branches()->count())->toBe(2)
            ->and($alphaBranch->commits()->pluck('hash')->all())->toContain($sharedCommitHash, $alphaCommitHash)
            ->and($mainBranch->commits()->pluck('hash')->all())->toContain($sharedCommitHash, $mainSecondHash);

        // Repeated sync must be idempotent
        $secondReports = $syncService->syncForRepository($repository);
        $totalCreatedOnSecondRun = array_sum(array_map(static fn ($report): int => $report->commitsCreated, $secondReports));
        $totalLinksOnSecondRun = array_sum(array_map(static fn ($report): int => $report->linksCreated, $secondReports));

        expect($totalCreatedOnSecondRun)->toBe(0)
            ->and($totalLinksOnSecondRun)->toBe(0)
            ->and(Commit::query()->where('repository_id', $repository->id)->count())->toBe(3)
            ->and(BranchCommit::query()->count())->toBe(4);

        // Branch memory must remain completely untouched by commit sync
        $alphaMemory = app(BranchMemoryService::class)->getCurrentMemory($alphaBranch);
        expect($alphaMemory?->version)->toBe(1)
            ->and($alphaMemory?->content->objective)->toBe('Mémoire humaine intacte');
    } finally {
        $temporaryRepo->cleanup();
    }
});

it('reads remote-tracking branches without running git fetch', function (): void {
    $remoteOriginRepo = TemporaryGitRepository::create('main');
    $localRepo = TemporaryGitRepository::create('main');

    try {
        $originCommit = $remoteOriginRepo->commitFile('README.md', "# Origin\n", 'Origin init');
        $localRepo->commitFile('README.md', "# Local\n", 'Local init');
        $localRepo->addRemote('origin', $remoteOriginRepo->path);
        // Simulate an already-present remote-tracking ref without calling git fetch in NativeGitClient
        $localRepo->runGit(['update-ref', 'refs/remotes/origin/release-1.0', trim($localRepo->runGit(['rev-parse', 'HEAD']))]);
        $localRepo->runGit(['symbolic-ref', 'refs/remotes/origin/HEAD', 'refs/remotes/origin/release-1.0']);

        $client = new NativeGitClient;

        $localOnly = collect($client->getBranches($localRepo->path, includeRemote: false));
        $withRemotes = collect($client->getBranches($localRepo->path, includeRemote: true))->keyBy('name');

        expect($localOnly->where('isRemote', true))->toHaveCount(0)
            ->and($withRemotes->has('origin/release-1.0'))->toBeTrue()
            ->and($withRemotes->get('origin/release-1.0')->isRemote)->toBeTrue()
            ->and($withRemotes->has('origin/HEAD'))->toBeFalse()
            ->and($originCommit)->not->toBeEmpty();
    } finally {
        $localRepo->cleanup();
        $remoteOriginRepo->cleanup();
    }
});
