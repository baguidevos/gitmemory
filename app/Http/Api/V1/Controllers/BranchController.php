<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Controllers;

use App\Application\Sessions\Actions\PrepareBranchResume;
use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
use App\Domain\Worktrees\Models\Worktree;
use App\Http\Api\V1\Controllers\Concerns\ResolvesPagination;
use App\Http\Api\V1\Resources\BranchResource;
use App\Http\Api\V1\Resources\CommitResource;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

final class BranchController extends Controller
{
    use ResolvesPagination;

    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'repository_id' => ['sometimes', 'uuid'],
            'status' => ['sometimes', 'string', Rule::enum(BranchStatus::class)],
            'include_deleted' => ['sometimes', 'boolean'],
        ]);

        $query = Branch::query()->orderByDesc('last_activity_at');

        if (isset($validated['repository_id']) && is_string($validated['repository_id'])) {
            $query->where('repository_id', $validated['repository_id']);
        }

        if (isset($validated['status']) && is_string($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (! (bool) ($validated['include_deleted'] ?? false)) {
            $query->whereNull('deleted_at');
        }

        return BranchResource::collection($query->paginate($this->resolvePerPage($request)));
    }

    public function show(Branch $branch): BranchResource
    {
        return new BranchResource($branch);
    }

    public function commits(Request $request, Branch $branch): AnonymousResourceCollection
    {
        $commits = $branch->commits()
            ->orderByDesc('commits.committed_at')
            ->paginate($this->resolvePerPage($request));

        return CommitResource::collection($commits);
    }

    public function resumeContext(Request $request, Branch $branch, PrepareBranchResume $prepareBranchResume): JsonResponse
    {
        $validated = $request->validate([
            'worktree_id' => ['sometimes', 'uuid'],
        ]);

        $worktree = null;

        if (isset($validated['worktree_id']) && is_string($validated['worktree_id'])) {
            $worktree = Worktree::query()
                ->where('repository_id', $branch->repository_id)
                ->find($validated['worktree_id']);
        }

        $context = $prepareBranchResume->execute($branch, $worktree);

        return response()->json([
            'data' => $context->toArray(),
        ]);
    }
}
