<?php

declare(strict_types=1);

use App\Application\Projects\Services\ProjectDiscoveryService;
use App\Domain\Events\Enums\GitEventType;
use App\Domain\Events\Models\GitEvent;
use App\Domain\Repositories\Models\Repository;
use App\Infrastructure\Filesystem\PathNormalizer;
use App\Infrastructure\Process\ProcessLifecycleService;
use App\Infrastructure\Watcher\Adapters\NodeFsRepositoryWatcher;
use App\Infrastructure\Watcher\Contracts\RepositoryWatcherInterface;
use App\Infrastructure\Watcher\DTOs\FilesystemChangeSignal;
use App\Infrastructure\Watcher\GitEventCollector;
use App\Infrastructure\Watcher\RepositoryWatchRegistry;
use App\Infrastructure\Watcher\Sources\FilesystemEventSource;
use App\Infrastructure\Watcher\WatcherManager;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Tests\Support\TemporaryGitRepository;

it('manages watcher lifecycle, unavailable repositories, and error recovery with a test adapter', function (): void {
    Queue::fake();
    $temporaryRepo = TemporaryGitRepository::create('main');

    try {
        $temporaryRepo->commitFile('README.md', "# Watcher Unit\n", 'Init');
        $report = app(ProjectDiscoveryService::class)->discover($temporaryRepo->path);
        $repository = $report->branchReports[0]->repository;

        $unavailableRepo = Repository::factory()->create([
            'path' => '/non/existent/repo-watcher-test',
            'normalized_path' => PathNormalizer::normalize('/non/existent/repo-watcher-test'),
        ]);

        $fakeWatcher = new class implements RepositoryWatcherInterface
        {
            public bool $running = false;

            public bool $shouldThrowOnce = false;

            /** @var array<string, string> */
            public array $watched = [];

            /** @var list<FilesystemChangeSignal> */
            public array $queuedSignals = [];

            public function engineName(): string
            {
                return 'fake-watcher';
            }

            public function isAvailable(): bool
            {
                return true;
            }

            public function isRunning(): bool
            {
                return $this->running;
            }

            public function watch(string $repositoryId, string $repositoryPath, string $gitDirectory): void
            {
                $this->watched[$repositoryId] = $gitDirectory;
            }

            public function unwatch(string $repositoryId): void
            {
                unset($this->watched[$repositoryId]);
            }

            public function start(): void
            {
                $this->running = true;
            }

            public function stop(): void
            {
                $this->running = false;
            }

            public function poll(): array
            {
                if ($this->shouldThrowOnce) {
                    $this->shouldThrowOnce = false;
                    throw new RuntimeException('Simulated watcher crash');
                }

                $signals = $this->queuedSignals;
                $this->queuedSignals = [];

                return $signals;
            }
        };

        $registry = app(RepositoryWatchRegistry::class);
        $collector = app(GitEventCollector::class);
        $eventSource = new FilesystemEventSource($fakeWatcher, $collector);
        $manager = new WatcherManager($registry, $fakeWatcher, $eventSource);

        expect($manager->addRepository($repository))->toBeTrue()
            ->and($manager->addRepository($unavailableRepo))->toBeFalse()
            ->and($unavailableRepo->refresh()->is_available)->toBeFalse()
            ->and($manager->watchedRepositories())->toHaveCount(1);

        $manager->start();
        expect($manager->isRunning())->toBeTrue();

        // Simulate crash and verify automatic recovery
        $fakeWatcher->shouldThrowOnce = true;
        expect($manager->tick())->toBe([])
            ->and($manager->lastError())->toBe('Simulated watcher crash')
            ->and($manager->isRunning())->toBeTrue();

        // Next tick delivers real signal and clears error
        $fakeWatcher->queuedSignals[] = new FilesystemChangeSignal(
            repositoryId: $repository->id,
            repositoryPath: $repository->path,
            changedRelativePath: 'refs/heads/main',
            occurredAt: CarbonImmutable::now(),
        );

        $results = $manager->tick(dispatchAsync: true);
        expect($results)->toHaveCount(1)
            ->and($results[0]->gitEvent?->event_type)->toBe(GitEventType::RepositoryChanged)
            ->and($manager->lastError())->toBeNull();

        $manager->removeRepository($repository->id);
        expect($manager->watchedRepositories())->toBeEmpty();

        $manager->stop();
        expect($manager->isRunning())->toBeFalse();
    } finally {
        $temporaryRepo->cleanup();
    }
});

it('detects real git reference changes with the live Node.js OS-native filesystem watcher', function (): void {
    Queue::fake();
    $lifecycle = new ProcessLifecycleService(sys_get_temp_dir().DIRECTORY_SEPARATOR.'git-memory-pids-'.bin2hex(random_bytes(4)));
    $watcher = new NodeFsRepositoryWatcher($lifecycle, debounceMs: 50);

    if (! $watcher->isAvailable()) {
        $this->markTestSkipped('Node.js is not available in this environment.');
    }

    $temporaryRepo = TemporaryGitRepository::create('main');

    try {
        $temporaryRepo->commitFile('README.md', "# Live Watcher\n", 'Initial commit');
        $report = app(ProjectDiscoveryService::class)->discover($temporaryRepo->path);
        $repository = $report->branchReports[0]->repository;

        $registry = app(RepositoryWatchRegistry::class);
        $collector = app(GitEventCollector::class);
        $eventSource = new FilesystemEventSource($watcher, $collector);
        $manager = new WatcherManager($registry, $watcher, $eventSource);

        $manager->addRepository($repository);
        $manager->start();

        // Give Node fs.watch a short moment to attach OS handles
        usleep(400_000);
        expect($manager->isRunning())->toBeTrue();

        // Trigger a real Git branch creation and commit
        $temporaryRepo->createBranch('feature/live-watched');
        $temporaryRepo->commitFile('watched.txt', "live change\n", 'Trigger watcher');

        $collected = [];

        for ($attempt = 0; $attempt < 20; $attempt++) {
            usleep(150_000);
            $batch = $manager->tick(dispatchAsync: false);

            if ($batch !== []) {
                $collected = [...$collected, ...$batch];
                break;
            }
        }

        $manager->stop();

        expect($manager->isRunning())->toBeFalse()
            ->and($collected)->not->toBeEmpty()
            ->and(GitEvent::query()->where('repository_id', $repository->id)->count())->toBeGreaterThanOrEqual(1);
    } finally {
        $watcher->stop();
        $temporaryRepo->cleanup();
    }
});
