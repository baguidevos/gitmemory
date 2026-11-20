<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Repositories\Models\Repository;
use App\Infrastructure\Git\Exceptions\GitException;
use App\Infrastructure\Git\Hooks\GitHookInstaller;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

final class GitMemoryHooksInstallCommand extends Command
{
    protected $signature = 'git-memory:hooks-install
        {repository? : Repository UUID or name}
        {--all : Install hooks on all registered repositories}';

    protected $description = 'Install non-destructive Git Memory relay hooks on registered repositories.';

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
                $report = $hookInstaller->install($repository);
                $this->info(sprintf(
                    '[%s] Installed %d hook(s) in %s (preserved existing: %d).',
                    $repository->name,
                    count($report->installed),
                    $report->hooksDirectory,
                    count($report->preservedExisting),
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
