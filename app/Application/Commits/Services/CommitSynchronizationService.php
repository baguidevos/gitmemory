<?php

declare(strict_types=1);

namespace App\Application\Commits\Services;

use App\Application\Commits\DTOs\CommitSyncReport;
use App\Domain\Branches\Models\Branch;
use App\Domain\Commits\Models\BranchCommit;
use App\Domain\Commits\Models\Commit;
use App\Domain\Repositories\Models\Repository;
use App\Infrastructure\Git\Contracts\GitClientInterface;
use App\Infrastructure\Git\Exceptions\GitException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class CommitSynchronizationService
{
    public function __construct(
        private readonly GitClientInterface $gitClient,
    ) {}

    public function syncForBranch(Branch $branch, int $limit = 50): CommitSyncReport
    {
        $repository = $branch->repository;

        if ($repository === null || ! $this->gitClient->isRepository($repository->path)) {
            throw GitException::notARepository($repository->path ?? '');
        }

        $gitCommits = $this->gitClient->getCommits($repository->path, $branch->name, $limit);
        $observedAt = CarbonImmutable::now();

        return DB::transaction(function () use ($repository, $branch, $gitCommits, $observedAt): CommitSyncReport {
            if ($gitCommits === []) {
                return new CommitSyncReport(
                    branch: $branch,
                    commitsCreated: 0,
                    commitsExisting: 0,
                    linksCreated: 0,
                );
            }

            $hashes = array_map(static fn ($gitCommit): string => $gitCommit->hash, $gitCommits);
            $existingByHash = Commit::query()
                ->where('repository_id', $repository->id)
                ->whereIn('hash', $hashes)
                ->get()
                ->keyBy('hash');

            $existingLinks = BranchCommit::query()
                ->where('branch_id', $branch->id)
                ->pluck('commit_id')
                ->flip();

            $commitsCreated = 0;
            $commitsExisting = 0;
            $linksCreated = 0;

            foreach ($gitCommits as $gitCommit) {
                $commit = $existingByHash->get($gitCommit->hash);

                if ($commit === null) {
                    $commit = Commit::query()->create([
                        'repository_id' => $repository->id,
                        'hash' => $gitCommit->hash,
                        'short_hash' => $gitCommit->shortHash,
                        'message' => $gitCommit->message,
                        'author_name' => $gitCommit->authorName,
                        'author_email' => $gitCommit->authorEmail,
                        'committed_at' => $gitCommit->committedAt,
                    ]);
                    $existingByHash->put($commit->hash, $commit);
                    $commitsCreated++;
                } else {
                    $commitsExisting++;
                }

                if (! $existingLinks->has($commit->id)) {
                    BranchCommit::query()->create([
                        'branch_id' => $branch->id,
                        'commit_id' => $commit->id,
                        'observed_at' => $observedAt,
                    ]);
                    $existingLinks->put($commit->id, true);
                    $linksCreated++;
                }
            }

            return new CommitSyncReport(
                branch: $branch,
                commitsCreated: $commitsCreated,
                commitsExisting: $commitsExisting,
                linksCreated: $linksCreated,
            );
        });
    }

    /**
     * @return list<CommitSyncReport>
     */
    public function syncForRepository(Repository $repository, int $limitPerBranch = 50): array
    {
        if (! $this->gitClient->isRepository($repository->path)) {
            throw GitException::notARepository($repository->path);
        }

        $activeBranches = $repository->branches()
            ->whereNull('deleted_at')
            ->get();

        $reports = [];

        foreach ($activeBranches as $branch) {
            $branch->setRelation('repository', $repository);
            $reports[] = $this->syncForBranch($branch, $limitPerBranch);
        }

        return $reports;
    }
}
