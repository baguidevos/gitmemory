<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Controllers;

use App\Application\Synchronization\Services\RepositorySyncService;
use App\Domain\Repositories\Models\Repository;
use App\Http\Api\V1\Controllers\Concerns\ResolvesPagination;
use App\Http\Api\V1\Resources\RepositoryResource;
use App\Http\Api\V1\Resources\WorktreeResource;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class RepositoryController extends Controller
{
    use ResolvesPagination;

    public function index(Request $request): AnonymousResourceCollection
    {
        $repositories = Repository::query()
            ->with('project')
            ->withCount(['worktrees', 'branches'])
            ->orderBy('name')
            ->paginate($this->resolvePerPage($request));

        return RepositoryResource::collection($repositories);
    }

    public function show(Repository $repository): RepositoryResource
    {
        $repository->load('project')->loadCount(['worktrees', 'branches']);

        return new RepositoryResource($repository);
    }

    public function worktrees(Request $request, Repository $repository): AnonymousResourceCollection
    {
        $worktrees = $repository->worktrees()
            ->with('branch')
            ->orderByDesc('is_primary')
            ->orderBy('path')
            ->paginate($this->resolvePerPage($request));

        return WorktreeResource::collection($worktrees);
    }

    public function sync(Request $request, Repository $repository, RepositorySyncService $syncService): JsonResponse
    {
        $validated = $request->validate([
            'include_remote_branches' => ['sometimes', 'boolean'],
        ]);

        $includeRemote = array_key_exists('include_remote_branches', $validated)
            ? (bool) $validated['include_remote_branches']
            : null;

        $report = $syncService->syncFull($repository, includeRemoteBranches: $includeRemote);
        $branchReport = $report->branchReport;

        $commitsCreated = array_sum(array_map(
            static fn ($commitReport): int => $commitReport->commitsCreated,
            $report->commitReports,
        ));

        return response()->json([
            'data' => [
                'repository_id' => $report->repository->id,
                'mode' => $report->mode,
                'was_available' => $report->wasAvailable,
                'was_skipped_due_to_lock' => $report->wasSkippedDueToLock,
                'branches_created' => $branchReport !== null ? $branchReport->branchesCreated : 0,
                'branches_updated' => $branchReport !== null ? $branchReport->branchesUpdated : 0,
                'worktrees_synced' => $branchReport !== null ? $branchReport->worktreesSynced : 0,
                'commits_created' => $commitsCreated,
            ],
        ]);
    }
}
