<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Controllers;

use App\Domain\Events\Enums\GitEventType;
use App\Domain\Events\Models\GitEvent;
use App\Http\Api\V1\Controllers\Concerns\ResolvesPagination;
use App\Http\Api\V1\Resources\GitEventResource;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

final class GitEventController extends Controller
{
    use ResolvesPagination;

    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'repository_id' => ['sometimes', 'uuid'],
            'worktree_id' => ['sometimes', 'uuid'],
            'branch_id' => ['sometimes', 'uuid'],
            'event_type' => ['sometimes', 'string', Rule::enum(GitEventType::class)],
            'processed' => ['sometimes', 'boolean'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date'],
        ]);

        $query = GitEvent::query()->orderByDesc('occurred_at');

        if (isset($validated['repository_id']) && is_string($validated['repository_id'])) {
            $query->where('repository_id', $validated['repository_id']);
        }

        if (isset($validated['worktree_id']) && is_string($validated['worktree_id'])) {
            $query->where('worktree_id', $validated['worktree_id']);
        }

        if (isset($validated['branch_id']) && is_string($validated['branch_id'])) {
            $query->where('branch_id', $validated['branch_id']);
        }

        if (isset($validated['event_type']) && is_string($validated['event_type'])) {
            $query->where('event_type', $validated['event_type']);
        }

        if (array_key_exists('processed', $validated)) {
            if ((bool) $validated['processed']) {
                $query->whereNotNull('processed_at');
            } else {
                $query->whereNull('processed_at');
            }
        }

        if (isset($validated['from']) && is_string($validated['from'])) {
            $query->where('occurred_at', '>=', $validated['from']);
        }

        if (isset($validated['to']) && is_string($validated['to'])) {
            $query->where('occurred_at', '<=', $validated['to']);
        }

        return GitEventResource::collection($query->paginate($this->resolvePerPage($request)));
    }

    public function show(GitEvent $event): GitEventResource
    {
        return new GitEventResource($event);
    }
}
