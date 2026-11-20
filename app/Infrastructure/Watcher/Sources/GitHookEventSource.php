<?php

declare(strict_types=1);

namespace App\Infrastructure\Watcher\Sources;

use App\Domain\Events\Enums\GitEventType;
use App\Infrastructure\Git\Contracts\GitClientInterface;
use App\Infrastructure\Watcher\Contracts\GitEventSourceInterface;
use App\Infrastructure\Watcher\DTOs\CollectedEventResult;
use App\Infrastructure\Watcher\DTOs\IncomingGitEvent;
use App\Infrastructure\Watcher\GitEventCollector;
use Carbon\CarbonImmutable;

final class GitHookEventSource implements GitEventSourceInterface
{
    private bool $active = false;

    public function __construct(
        private readonly GitEventCollector $collector,
        private readonly GitClientInterface $gitClient,
    ) {}

    public function name(): string
    {
        return 'git_hook';
    }

    public function start(): void
    {
        $this->active = true;
    }

    public function stop(): void
    {
        $this->active = false;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    /**
     * @param  list<string>  $hookArguments
     */
    public function ingestHook(
        string $hookName,
        string $repositoryPath,
        array $hookArguments = [],
        ?string $worktreePath = null,
        ?bool $dispatchAsync = null,
    ): CollectedEventResult {
        $normalizedHook = strtolower(trim($hookName));

        if ($normalizedHook === 'post-checkout') {
            $checkoutFlag = $hookArguments[2] ?? '1';

            if ($checkoutFlag === '0') {
                return new CollectedEventResult(
                    gitEvent: null,
                    ignoredReason: 'FILE_ONLY_CHECKOUT',
                );
            }
        }

        $eventType = match ($normalizedHook) {
            'post-checkout' => GitEventType::BranchSwitched,
            'post-commit' => GitEventType::CommitCreated,
            'post-merge' => GitEventType::BranchMerged,
            'post-rewrite' => GitEventType::HistoryRewritten,
            default => null,
        };

        if ($eventType === null) {
            return new CollectedEventResult(
                gitEvent: null,
                ignoredReason: 'UNSUPPORTED_HOOK',
            );
        }

        $effectivePath = $worktreePath ?? $repositoryPath;
        $branchName = $this->gitClient->isRepository($effectivePath)
            ? $this->gitClient->getCurrentBranch($effectivePath)
            : null;

        $commitHash = null;

        if ($this->gitClient->isRepository($effectivePath)) {
            $recentCommits = $this->gitClient->getCommits($effectivePath, limit: 1);
            $commitHash = $recentCommits[0]->hash ?? null;
        }

        $incomingEvent = new IncomingGitEvent(
            repositoryPath: $repositoryPath,
            eventType: $eventType,
            source: $this->name(),
            occurredAt: CarbonImmutable::now(),
            worktreePath: $effectivePath,
            branchName: $branchName,
            commitHash: $commitHash,
            payload: [
                'hook' => $normalizedHook,
                'arguments' => $hookArguments,
            ],
        );

        return $this->collector->collect($incomingEvent, $dispatchAsync);
    }
}
