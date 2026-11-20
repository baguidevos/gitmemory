<?php

declare(strict_types=1);

namespace App\Infrastructure\Watcher;

use App\Domain\Repositories\Models\Repository;
use App\Infrastructure\Git\Contracts\GitClientInterface;

final class RepositoryWatchRegistry
{
    /**
     * @var array<string, array{repository_id: string, repository_path: string, git_directory: string}>
     */
    private array $targets = [];

    public function __construct(
        private readonly GitClientInterface $gitClient,
    ) {}

    public function register(Repository $repository): bool
    {
        if (! $this->gitClient->isRepository($repository->path)) {
            $repository->forceFill(['is_available' => false])->save();
            unset($this->targets[$repository->id]);

            return false;
        }

        $gitDirectory = $this->gitClient->getGitDirectory($repository->path);

        $this->targets[$repository->id] = [
            'repository_id' => $repository->id,
            'repository_path' => $repository->path,
            'git_directory' => $gitDirectory,
        ];

        return true;
    }

    public function unregister(string $repositoryId): void
    {
        unset($this->targets[$repositoryId]);
    }

    public function has(string $repositoryId): bool
    {
        return isset($this->targets[$repositoryId]);
    }

    /**
     * @return list<array{repository_id: string, repository_path: string, git_directory: string}>
     */
    public function all(): array
    {
        return array_values($this->targets);
    }

    public function clear(): void
    {
        $this->targets = [];
    }
}
