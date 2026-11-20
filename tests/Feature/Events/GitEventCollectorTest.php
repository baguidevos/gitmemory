<?php

declare(strict_types=1);

use App\Domain\Events\Enums\GitEventType;
use App\Domain\Events\GitEventReceived;
use App\Domain\Events\Models\GitEvent;
use App\Domain\Repositories\Models\Repository;
use App\Infrastructure\Filesystem\PathNormalizer;
use App\Infrastructure\Watcher\DTOs\IncomingGitEvent;
use App\Infrastructure\Watcher\GitEventCollector;
use App\Infrastructure\Watcher\Sources\GitHookEventSource;
use App\Jobs\ProcessGitEventJob;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\Support\TemporaryGitRepository;

it('collects valid events, deduplicates identical events, and rejects invalid or unknown repositories', function (): void {
    Event::fake([GitEventReceived::class]);
    Queue::fake();

    $repository = Repository::factory()->create([
        'path' => 'C:/workspace/demo-repo',
        'normalized_path' => PathNormalizer::normalize('C:/workspace/demo-repo'),
    ]);

    $collector = app(GitEventCollector::class);
    $occurredAt = CarbonImmutable::parse('2026-11-20T20:00:00Z');

    $incoming = new IncomingGitEvent(
        repositoryPath: 'C:/workspace/demo-repo',
        eventType: GitEventType::CommitCreated,
        source: 'git_hook',
        occurredAt: $occurredAt,
        branchName: 'main',
        commitHash: 'abc123456789',
    );

    $first = $collector->collect($incoming, dispatchAsync: true);
    $duplicate = $collector->collect($incoming, dispatchAsync: true);

    expect($first->gitEvent)->not->toBeNull()
        ->and($first->wasDuplicate)->toBeFalse()
        ->and($duplicate->wasDuplicate)->toBeTrue()
        ->and($duplicate->gitEvent?->id)->toBe($first->gitEvent?->id)
        ->and(GitEvent::query()->count())->toBe(1);

    Event::assertDispatchedTimes(GitEventReceived::class, 1);
    Queue::assertPushed(ProcessGitEventJob::class, 1);

    // Invalid event data
    $invalid = $collector->collect(new IncomingGitEvent(
        repositoryPath: '   ',
        eventType: GitEventType::RepositoryChanged,
        source: 'watcher',
    ));
    expect($invalid->gitEvent)->toBeNull()
        ->and($invalid->ignoredReason)->toBe('INVALID_EVENT_DATA');

    // Unknown repository
    $unknown = $collector->collect(new IncomingGitEvent(
        repositoryPath: 'C:/workspace/unknown-repo',
        eventType: GitEventType::RepositoryChanged,
        source: 'watcher',
    ));
    expect($unknown->gitEvent)->toBeNull()
        ->and($unknown->ignoredReason)->toBe('UNKNOWN_REPOSITORY');
});

it('parses post-checkout and post-commit hook notifications and ignores file-only checkouts', function (): void {
    Queue::fake();
    $temporaryRepo = TemporaryGitRepository::create('main');

    try {
        $temporaryRepo->commitFile('README.md', "# Hook\n", 'Init');
        $repository = Repository::factory()->create([
            'path' => $temporaryRepo->path,
            'normalized_path' => PathNormalizer::normalize($temporaryRepo->path),
        ]);

        $hookSource = app(GitHookEventSource::class);

        // File-only checkout (flag = 0) must be ignored
        $fileCheckout = $hookSource->ingestHook('post-checkout', $repository->path, ['aaa', 'bbb', '0']);
        expect($fileCheckout->gitEvent)->toBeNull()
            ->and($fileCheckout->ignoredReason)->toBe('FILE_ONLY_CHECKOUT');

        // Branch checkout (flag = 1) must be recorded
        $branchCheckout = $hookSource->ingestHook('post-checkout', $repository->path, ['aaa', 'bbb', '1']);
        expect($branchCheckout->gitEvent)->not->toBeNull()
            ->and($branchCheckout->gitEvent?->event_type)->toBe(GitEventType::BranchSwitched);

        // Post-commit must be recorded
        $postCommit = $hookSource->ingestHook('post-commit', $repository->path);
        expect($postCommit->gitEvent)->not->toBeNull()
            ->and($postCommit->gitEvent?->event_type)->toBe(GitEventType::CommitCreated)
            ->and($postCommit->gitEvent?->payload['commit_hash'])->not->toBeNull();
    } finally {
        $temporaryRepo->cleanup();
    }
});
