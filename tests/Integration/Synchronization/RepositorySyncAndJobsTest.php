<?php

declare(strict_types=1);

use App\Application\Projects\Services\ProjectDiscoveryService;
use App\Application\Synchronization\Services\RepositorySyncService;
use App\Domain\Branches\Models\Branch;
use App\Domain\Commits\Models\Commit;
use App\Domain\Events\BranchCreated;
use App\Domain\Events\BranchDeleted;
use App\Domain\Events\BranchSwitched;
use App\Domain\Events\CommitDetected;
use App\Domain\Events\Enums\GitEventType;
use App\Domain\Events\Models\GitEvent;
use App\Domain\Events\RepositoryUnavailable;
use App\Domain\Events\WorktreeCreated;
use App\Jobs\CleanupOldGitEventsJob;
use App\Jobs\ProcessGitEventJob;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Tests\Support\TemporaryGitRepository;

it('performs full and incremental synchronization, dispatches confirmed domain events, and handles out-of-order events', function (): void {
    $temporaryRepo = TemporaryGitRepository::create('main');

    try {
        $temporaryRepo->commitFile('README.md', "# Sync\n", 'Initial commit');
        $report = app(ProjectDiscoveryService::class)->discover($temporaryRepo->path);
        $repository = $report->branchReports[0]->repository;
        $syncService = app(RepositorySyncService::class);

        // Initial full sync
        $fullReport = $syncService->syncFull($repository);
        expect($fullReport->wasAvailable)->toBeTrue()
            ->and(Commit::query()->where('repository_id', $repository->id)->count())->toBe(1);

        Event::fake([
            BranchCreated::class,
            BranchDeleted::class,
            BranchSwitched::class,
            CommitDetected::class,
            WorktreeCreated::class,
        ]);

        // Create branch + commit + secondary worktree in Git
        $temporaryRepo->createBranch('feature/sync-test');
        $temporaryRepo->commitFile('feature.php', "<?php\n", 'Add feature file');
        $temporaryRepo->addWorktree('feature/worktree-sync');

        // Process an out-of-order / older commit event first -> Git remains source of truth
        $commitEvent = GitEvent::factory()->for($repository)->create([
            'event_type' => GitEventType::CommitCreated,
            'payload' => ['branch' => 'feature/sync-test'],
            'occurred_at' => CarbonImmutable::now()->subMinutes(10),
        ]);

        $incrementalReport = $syncService->syncIncremental($repository, $commitEvent);

        expect($incrementalReport->mode)->toBe('incremental_commit')
            ->and($incrementalReport->wasAvailable)->toBeTrue()
            ->and(Branch::query()->where('repository_id', $repository->id)->where('name', 'feature/sync-test')->exists())->toBeTrue()
            ->and(Commit::query()->where('repository_id', $repository->id)->count())->toBe(2);

        Event::assertDispatched(BranchCreated::class);
        Event::assertDispatched(BranchSwitched::class);
        Event::assertDispatched(CommitDetected::class);
        Event::assertDispatched(WorktreeCreated::class);

        // Delete a branch and reconcile via incremental branch event
        $temporaryRepo->checkout('main');
        $temporaryRepo->deleteBranch('feature/sync-test');

        $deleteEvent = GitEvent::factory()->for($repository)->create([
            'event_type' => GitEventType::BranchDeleted,
        ]);

        $syncService->syncIncremental($repository, $deleteEvent);

        expect(
            Branch::query()->where('repository_id', $repository->id)->where('name', 'feature/sync-test')->firstOrFail()->isDeleted(),
        )->toBeTrue();
        Event::assertDispatched(BranchDeleted::class);
    } finally {
        $temporaryRepo->cleanup();
    }
});

it('handles unavailable repositories, concurrent sync locks, job idempotence, and event retention cleanup', function (): void {
    Event::fake([RepositoryUnavailable::class]);

    $temporaryRepo = TemporaryGitRepository::create('main');
    $temporaryRepo->commitFile('README.md', "# Jobs\n", 'Init');

    $report = app(ProjectDiscoveryService::class)->discover($temporaryRepo->path);
    $repository = $report->branchReports[0]->repository;
    $syncService = app(RepositorySyncService::class);

    try {
        // 1. Simulate concurrent lock on the same repository
        $lock = Cache::lock('git-memory:sync:'.$repository->id, 60);
        expect($lock->get())->toBeTrue();

        $lockedReport = $syncService->syncFull($repository);
        expect($lockedReport->wasSkippedDueToLock)->toBeTrue();
        $lock->release();

        // 2. ProcessGitEventJob marks event processed and is idempotent on replay
        $gitEvent = GitEvent::factory()->for($repository)->create([
            'event_type' => GitEventType::RepositoryChanged,
            'processed_at' => null,
        ]);

        (new ProcessGitEventJob($gitEvent->id, $repository->id))->handle($syncService);
        expect($gitEvent->refresh()->isProcessed())->toBeTrue();

        $firstProcessedAt = $gitEvent->processed_at;
        (new ProcessGitEventJob($gitEvent->id, $repository->id))->handle($syncService);
        expect($gitEvent->refresh()->processed_at?->equalTo($firstProcessedAt))->toBeTrue();

        // 3. CleanupOldGitEventsJob deletes only old processed events, never unprocessed ones
        $oldProcessed = GitEvent::factory()->for($repository)->create([
            'processed_at' => CarbonImmutable::now()->subDays(45),
        ]);
        $oldUnprocessed = GitEvent::factory()->for($repository)->create([
            'occurred_at' => CarbonImmutable::now()->subDays(45),
            'processed_at' => null,
        ]);

        (new CleanupOldGitEventsJob(retentionDays: 30))->handle();

        expect(GitEvent::query()->whereKey($oldProcessed->id)->exists())->toBeFalse()
            ->and(GitEvent::query()->whereKey($oldUnprocessed->id)->exists())->toBeTrue();
    } finally {
        $temporaryRepo->cleanup();
    }

    // 4. Repository disappears -> marked unavailable & event dispatched
    $unavailableReport = $syncService->syncFull($repository);
    expect($unavailableReport->wasAvailable)->toBeFalse()
        ->and($repository->refresh()->is_available)->toBeFalse();
    Event::assertDispatched(RepositoryUnavailable::class);
});
