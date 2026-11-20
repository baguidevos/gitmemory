<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Repositories\Models\Repository;
use App\Infrastructure\Process\ProcessLifecycleService;
use App\Infrastructure\Watcher\WatcherManager;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

final class GitMemoryWatchCommand extends Command
{
    protected $signature = 'git-memory:watch
        {repository? : Optional repository UUID or name}
        {--once : Start watcher, run one poll cycle, and exit cleanly}';

    protected $description = 'Watch registered Git repositories for branch, ref, and worktree changes.';

    private bool $shouldKeepRunning = true;

    public function handle(
        WatcherManager $watcherManager,
        ProcessLifecycleService $processLifecycle,
    ): int {
        if (! $watcherManager->isAvailable()) {
            $this->error(sprintf('Watcher engine "%s" is not available on this machine.', $watcherManager->engineName()));

            return self::FAILURE;
        }

        if (! (bool) $this->option('once') && $processLifecycle->isServiceRunning('watcher')) {
            $this->error('A Git Memory watcher process is already running.');

            return self::FAILURE;
        }

        $repositories = $this->resolveRepositories();

        if ($repositories->isEmpty()) {
            $this->warn('No registered repositories found to watch.');

            return self::SUCCESS;
        }

        $watchedCount = 0;

        foreach ($repositories as $repository) {
            if ($watcherManager->addRepository($repository)) {
                $watchedCount++;
            } else {
                $this->warn(sprintf('Repository "%s" is unavailable and was skipped.', $repository->name));
            }
        }

        if ($watchedCount === 0) {
            $this->warn('No available repositories to watch.');

            return self::FAILURE;
        }

        $currentPid = getmypid();

        if (is_int($currentPid) && ! (bool) $this->option('once')) {
            $processLifecycle->registerProcess('watcher', $currentPid);
        }

        if (extension_loaded('pcntl')) {
            $this->trap([SIGINT, SIGTERM], function (): void {
                $this->shouldKeepRunning = false;
            });
        }

        $configuredPollMs = config('git-memory.watcher.poll_interval_ms', 250);
        $pollIntervalUs = (is_numeric($configuredPollMs) ? max(50, (int) $configuredPollMs) : 250) * 1000;

        try {
            $watcherManager->start();
            $this->info(sprintf(
                'Watching %d repository(ies) using engine "%s".',
                $watchedCount,
                $watcherManager->engineName(),
            ));

            if ((bool) $this->option('once')) {
                usleep($pollIntervalUs);
                $results = $watcherManager->tick();
                $this->line(sprintf('Poll completed: %d event(s) collected.', count($results)));

                return self::SUCCESS;
            }

            while ($this->shouldKeepRunning) {
                $results = $watcherManager->tick();

                foreach ($results as $result) {
                    if ($result->gitEvent !== null && ! $result->wasDuplicate) {
                        $this->line(sprintf(
                            '[%s] Event collected: %s',
                            $result->gitEvent->occurred_at->format('H:i:s'),
                            $result->gitEvent->event_type->value,
                        ));
                    }
                }

                usleep($pollIntervalUs);
            }
        } finally {
            $watcherManager->stop();

            if (! (bool) $this->option('once')) {
                $processLifecycle->clearRegistration('watcher');
            }
        }

        $this->info('Watcher stopped cleanly.');

        return self::SUCCESS;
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

        return Repository::query()->where('is_available', true)->get();
    }
}
