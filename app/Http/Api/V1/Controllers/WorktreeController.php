<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Controllers;

use App\Domain\Worktrees\Models\Worktree;
use App\Http\Api\V1\Controllers\Concerns\ResolvesPagination;
use App\Http\Api\V1\Resources\BranchResource;
use App\Http\Api\V1\Resources\SessionResource;
use App\Http\Api\V1\Resources\WorktreeResource;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class WorktreeController extends Controller
{
    use ResolvesPagination;

    public function index(Request $request): AnonymousResourceCollection
    {
        $worktrees = Worktree::query()
            ->with('branch')
            ->orderByDesc('is_primary')
            ->orderBy('path')
            ->paginate($this->resolvePerPage($request));

        return WorktreeResource::collection($worktrees);
    }

    public function show(Worktree $worktree): WorktreeResource
    {
        $worktree->load('branch');

        return new WorktreeResource($worktree);
    }

    public function branches(Request $request, Worktree $worktree): AnonymousResourceCollection
    {
        $branches = $worktree->repository?->branches()
            ->whereNull('deleted_at')
            ->orderByDesc('last_activity_at')
            ->paginate($this->resolvePerPage($request));

        return BranchResource::collection($branches ?? []);
    }

    public function sessions(Request $request, Worktree $worktree): AnonymousResourceCollection
    {
        $sessions = $worktree->sessions()
            ->with('intervals')
            ->withCount('notes')
            ->paginate($this->resolvePerPage($request));

        return SessionResource::collection($sessions);
    }
}
