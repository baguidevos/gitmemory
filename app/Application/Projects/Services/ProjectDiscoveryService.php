<?php

declare(strict_types=1);

namespace App\Application\Projects\Services;

use App\Application\Branches\Services\BranchDiscoveryService;
use App\Application\Projects\DTOs\ProjectDiscoveryReport;
use App\Domain\Projects\Enums\ProjectStatus;
use App\Domain\Projects\Models\Project;
use App\Domain\Repositories\Models\Repository;
use App\Infrastructure\Filesystem\PathNormalizer;
use App\Infrastructure\Git\Contracts\GitClientInterface;
use Carbon\CarbonImmutable;
use FilesystemIterator;
use Illuminate\Support\Str;
use SplFileInfo;
use UnexpectedValueException;

final class ProjectDiscoveryService
{
    public function __construct(
        private readonly GitClientInterface $gitClient,
        private readonly BranchDiscoveryService $branchDiscoveryService,
    ) {}

    public function discover(
        string $rootPath,
        ?string $projectName = null,
        ?int $maxDepth = null,
    ): ProjectDiscoveryReport {
        $resolvedRoot = PathNormalizer::resolveExistingDirectory($rootPath);
        $configuredDepth = config('git-memory.discovery.max_depth', 4);
        $effectiveMaxDepth = $maxDepth ?? (is_numeric($configuredDepth) ? (int) $configuredDepth : 4);

        $repositoryPaths = $this->findPrimaryRepositoryPaths($resolvedRoot, max(0, $effectiveMaxDepth));
        $resolvedName = $projectName !== null && trim($projectName) !== ''
            ? trim($projectName)
            : basename($resolvedRoot);

        [$project, $projectWasCreated] = $this->findOrCreateProject($resolvedName);

        $repositoriesCreated = 0;
        $repositoriesUpdated = 0;
        $branchReports = [];

        foreach ($repositoryPaths as $repositoryPath) {
            [$repository, $wasCreated] = $this->syncRepositoryRecord($project, $repositoryPath);

            if ($wasCreated) {
                $repositoriesCreated++;
            } else {
                $repositoriesUpdated++;
            }

            $branchReports[] = $this->branchDiscoveryService->discoverForRepository($repository);
        }

        return new ProjectDiscoveryReport(
            project: $project->refresh(),
            projectWasCreated: $projectWasCreated,
            repositoriesCreated: $repositoriesCreated,
            repositoriesUpdated: $repositoriesUpdated,
            branchReports: $branchReports,
        );
    }

    /**
     * @return list<string>
     */
    private function findPrimaryRepositoryPaths(string $rootDirectory, int $maxDepth): array
    {
        $discoveredByNormalizedPath = [];

        if ($this->gitClient->isRepository($rootDirectory)) {
            $primaryPath = $this->resolvePrimaryRepositoryRoot($rootDirectory);
            $discoveredByNormalizedPath[PathNormalizer::normalize($primaryPath)] = $primaryPath;

            return array_values($discoveredByNormalizedPath);
        }

        $ignoredDirectories = $this->configuredIgnoredDirectories();
        $this->scanDirectory($rootDirectory, 0, $maxDepth, $ignoredDirectories, $discoveredByNormalizedPath);

        return array_values($discoveredByNormalizedPath);
    }

    /**
     * @param  list<string>  $ignoredDirectories
     * @param  array<string, string>  $discoveredByNormalizedPath
     */
    private function scanDirectory(
        string $directory,
        int $currentDepth,
        int $maxDepth,
        array $ignoredDirectories,
        array &$discoveredByNormalizedPath,
    ): void {
        if ($currentDepth > $maxDepth) {
            return;
        }

        if ($this->hasGitMarker($directory) && $this->gitClient->isRepository($directory)) {
            $primaryPath = $this->resolvePrimaryRepositoryRoot($directory);
            $discoveredByNormalizedPath[PathNormalizer::normalize($primaryPath)] = $primaryPath;

            return;
        }

        if ($currentDepth === $maxDepth) {
            return;
        }

        try {
            $iterator = new FilesystemIterator($directory, FilesystemIterator::SKIP_DOTS);
        } catch (UnexpectedValueException) {
            return;
        }

        foreach ($iterator as $entry) {
            if (! $entry instanceof SplFileInfo || ! $entry->isDir() || $entry->isLink()) {
                continue;
            }

            $folderName = $entry->getFilename();

            if (
                str_starts_with($folderName, '.')
                || in_array($folderName, $ignoredDirectories, true)
                || in_array(strtolower($folderName), ['appdata', 'windows', 'program files', 'program files (x86)', 'programdata', '$recycle.bin', 'system volume information'], true)
            ) {
                continue;
            }

            $this->scanDirectory(
                $entry->getPathname(),
                $currentDepth + 1,
                $maxDepth,
                $ignoredDirectories,
                $discoveredByNormalizedPath,
            );
        }
    }

    private function hasGitMarker(string $directory): bool
    {
        $gitEntryPath = $directory.DIRECTORY_SEPARATOR.'.git';

        return is_dir($gitEntryPath) || is_file($gitEntryPath);
    }

    private function resolvePrimaryRepositoryRoot(string $repositoryPath): string
    {
        $worktrees = $this->gitClient->getWorktrees($repositoryPath);

        foreach ($worktrees as $worktree) {
            if ($worktree->isPrimary) {
                return $worktree->path;
            }
        }

        return $this->gitClient->getRepositoryRoot($repositoryPath);
    }

    /**
     * @return array{0: Project, 1: bool}
     */
    private function findOrCreateProject(string $name): array
    {
        $slug = Str::slug($name);
        $resolvedSlug = $slug !== '' ? $slug : 'project-'.strtolower(Str::random(6));

        $existingProject = Project::query()->where('slug', $resolvedSlug)->first();

        if ($existingProject !== null) {
            return [$existingProject, false];
        }

        $createdProject = Project::query()->create([
            'name' => $name,
            'slug' => $resolvedSlug,
            'status' => ProjectStatus::Active,
        ]);

        return [$createdProject, true];
    }

    /**
     * @return array{0: Repository, 1: bool}
     */
    private function syncRepositoryRecord(Project $project, string $repositoryPath): array
    {
        $normalizedPath = PathNormalizer::normalize($repositoryPath);
        $gitDirectory = $this->gitClient->getGitDirectory($repositoryPath);
        $defaultBranch = $this->gitClient->getDefaultBranch($repositoryPath);
        $remoteUrl = $this->gitClient->getRemoteUrl($repositoryPath);
        $observedAt = CarbonImmutable::now();

        $existingRepository = Repository::query()
            ->where('normalized_path', $normalizedPath)
            ->first();

        if ($existingRepository !== null) {
            $existingRepository->forceFill([
                'path' => $repositoryPath,
                'git_directory' => $gitDirectory,
                'default_branch' => $defaultBranch,
                'remote_url' => $remoteUrl,
                'last_scanned_at' => $observedAt,
                'is_available' => true,
            ])->save();

            return [$existingRepository, false];
        }

        $createdRepository = Repository::query()->create([
            'project_id' => $project->id,
            'name' => basename($repositoryPath),
            'path' => $repositoryPath,
            'normalized_path' => $normalizedPath,
            'git_directory' => $gitDirectory,
            'default_branch' => $defaultBranch,
            'remote_url' => $remoteUrl,
            'last_scanned_at' => $observedAt,
            'is_available' => true,
        ]);

        return [$createdRepository, true];
    }

    /**
     * @return list<string>
     */
    private function configuredIgnoredDirectories(): array
    {
        $configured = config('git-memory.discovery.ignored_directories', []);

        if (! is_array($configured)) {
            return ['.git', 'vendor', 'node_modules'];
        }

        return array_values(array_filter($configured, static fn (mixed $name): bool => is_string($name)));
    }
}
