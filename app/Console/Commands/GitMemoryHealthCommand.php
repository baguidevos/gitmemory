<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Events\Models\GitEvent;
use App\Domain\Repositories\Models\Repository;
use App\Infrastructure\Git\Contracts\GitClientInterface;
use App\Infrastructure\Git\Hooks\GitHookInstaller;
use App\Infrastructure\Watcher\WatcherManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;
use Throwable;

final class GitMemoryHealthCommand extends Command
{
    protected $signature = 'git-memory:health';

    protected $description = 'Inspect SQLite, Git, repositories, hooks, watcher, queue, and pending event health.';

    public function handle(
        GitClientInterface $gitClient,
        GitHookInstaller $hookInstaller,
        WatcherManager $watcherManager,
    ): int {
        $rows = [];
        $hasCriticalFailure = false;

        // 1. SQLite check
        try {
            DB::select('SELECT 1');
            $rows[] = ['SQLite', 'OK', sprintf('Driver: %s', DB::getDriverName())];
        } catch (Throwable $exception) {
            $hasCriticalFailure = true;
            $rows[] = ['SQLite', 'ERROR', $exception->getMessage()];
        }

        // 2. Git binary check
        $configuredBinary = config('git-memory.git.binary', 'git');
        $gitBinary = is_string($configuredBinary) ? $configuredBinary : 'git';
        $gitProbe = new Process([$gitBinary, '--version'], timeout: 5);
        $gitProbe->run();

        if ($gitProbe->isSuccessful()) {
            $rows[] = ['Git CLI', 'OK', trim($gitProbe->getOutput())];
        } else {
            $hasCriticalFailure = true;
            $rows[] = ['Git CLI', 'ERROR', 'Unable to execute git binary'];
        }

        // 3. Repositories availability & hooks
        $repositories = Repository::query()->get();
        $availableRepos = 0;
        $reposWithFullHooks = 0;

        foreach ($repositories as $repository) {
            if ($gitClient->isRepository($repository->path)) {
                $availableRepos++;
                $hookStatuses = $hookInstaller->inspect($repository);

                if ($hookStatuses !== [] && ! in_array('missing', $hookStatuses, true) && ! in_array('custom_only', $hookStatuses, true)) {
                    $reposWithFullHooks++;
                }
            }
        }

        $rows[] = [
            'Repositories',
            $repositories->count() === $availableRepos ? 'OK' : 'WARN',
            sprintf('%d / %d available', $availableRepos, $repositories->count()),
        ];

        $rows[] = [
            'Git Hooks',
            $repositories->isEmpty() || $reposWithFullHooks === $availableRepos ? 'OK' : 'INFO',
            sprintf('%d / %d repositories with managed hooks', $reposWithFullHooks, $availableRepos),
        ];

        // 4. Watcher availability
        $rows[] = [
            'Watcher Engine',
            $watcherManager->isAvailable() ? 'OK' : 'WARN',
            sprintf('%s (%s)', $watcherManager->engineName(), $watcherManager->isAvailable() ? 'available' : 'missing'),
        ];

        // 5. Queue & pending events
        $pendingJobs = Schema::hasTable('jobs') ? DB::table('jobs')->count() : 0;
        $failedJobs = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
        $pendingEvents = GitEvent::query()->whereNull('processed_at')->count();

        $rows[] = [
            'Queue',
            $failedJobs === 0 ? 'OK' : 'WARN',
            sprintf('pending jobs: %d, failed jobs: %d', $pendingJobs, $failedJobs),
        ];

        $rows[] = [
            'Git Events',
            $pendingEvents === 0 ? 'OK' : 'INFO',
            sprintf('unprocessed events: %d', $pendingEvents),
        ];

        $this->table(['Component', 'Status', 'Details'], $rows);

        return $hasCriticalFailure ? self::FAILURE : self::SUCCESS;
    }
}
