<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Repositories\Models\Repository;
use App\Infrastructure\Git\Exceptions\GitException;
use App\Infrastructure\Git\Hooks\GitHookInstaller;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

final class GitMemoryHooksRemoveCommand extends Command
{
    protected $signature = 'git-memory:hooks-remove
        {repository? : Repository UUID or name}
        {--all : Remove hooks from all registered repositories}';

    protected $description = 'Remove Git Memory hooks and restore any preserved user hooks.';

    public function handle(GitHookInstaller $hookInstaller): int
    {
        $repositories = $this->resolveRepositories();

        if ($repositories->isEmpty()) {
            $this->warn('No matching repositories found.');

            return self::SUCCESS;
        }

        $hasFailure = false;

        foreach ($repositories as $repository) {
            try {
                $report = $hookInstaller->remove($repository);
                $this->info(sprintf(
                    '[%s] Removed %d hook(s), restored %d previous hook(s).',
                    $repository->name,
                    count($report->removed),
                    count($report->restoredExisting),
                ));
            } catch (GitException $exception) {
                $hasFailure = true;
                $this->error(sprintf('[%s] %s: %s', $repository->name, $exception->errorCode->value, $exception->getMessage()));
            }
        }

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
