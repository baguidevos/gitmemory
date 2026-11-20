<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Controllers;

use App\Application\Sessions\Actions\CompleteSession;
use App\Application\Sessions\Actions\PauseSession;
use App\Application\Sessions\Actions\ResumeSession;
use App\Application\Sessions\Actions\StartSession;
use App\Application\Sessions\DTOs\SessionSummaryData;
use App\Application\Sessions\Services\SessionSummaryService;
use App\Domain\Branches\Models\Branch;
use App\Domain\Sessions\Enums\SessionStatus;
use App\Domain\Sessions\Models\Session;
use App\Domain\Worktrees\Models\Worktree;
use App\Http\Api\V1\Controllers\Concerns\ResolvesPagination;
use App\Http\Api\V1\Requests\CompleteSessionRequest;
use App\Http\Api\V1\Requests\StartSessionRequest;
use App\Http\Api\V1\Requests\UpdateSessionSummaryRequest;
use App\Http\Api\V1\Resources\SessionResource;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

final class SessionController extends Controller
{
    use ResolvesPagination;

    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'worktree_id' => ['sometimes', 'uuid'],
            'branch_id' => ['sometimes', 'uuid'],
            'status' => ['sometimes', 'string', Rule::enum(SessionStatus::class)],
        ]);

        $query = Session::query()
            ->with('intervals')
            ->withCount('notes')
            ->orderByDesc('started_at');

        if (isset($validated['worktree_id']) && is_string($validated['worktree_id'])) {
            $query->where('worktree_id', $validated['worktree_id']);
        }

        if (isset($validated['branch_id']) && is_string($validated['branch_id'])) {
            $query->where('branch_id', $validated['branch_id']);
        }

        if (isset($validated['status']) && is_string($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        return SessionResource::collection($query->paginate($this->resolvePerPage($request)));
    }

    public function show(Session $session): SessionResource
    {
        $session->load('intervals')->loadCount('notes');

        return new SessionResource($session);
    }

    public function start(StartSessionRequest $request, Worktree $worktree, StartSession $startSession): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        $branch = isset($validated['branch_id']) && is_string($validated['branch_id'])
            ? Branch::query()->find($validated['branch_id'])
            : null;

        $session = $startSession->execute(
            worktree: $worktree,
            branch: $branch,
            objective: is_string($validated['objective'] ?? null) ? $validated['objective'] : null,
        );

        $session->loadCount('notes');

        return (new SessionResource($session))
            ->response()
            ->setStatusCode(201);
    }

    public function pause(Session $session, PauseSession $pauseSession): SessionResource
    {
        $paused = $pauseSession->execute($session);
        $paused->loadCount('notes');

        return new SessionResource($paused);
    }

    public function resume(Session $session, ResumeSession $resumeSession): SessionResource
    {
        $resumed = $resumeSession->execute($session);
        $resumed->loadCount('notes');

        return new SessionResource($resumed);
    }

    public function complete(
        CompleteSessionRequest $request,
        Session $session,
        CompleteSession $completeSession,
    ): SessionResource {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        $completed = $completeSession->execute(
            session: $session,
            summary: is_string($validated['summary'] ?? null) ? $validated['summary'] : null,
            nextAction: is_string($validated['next_action'] ?? null) ? $validated['next_action'] : null,
        );

        $completed->loadCount('notes');

        return new SessionResource($completed);
    }

    public function updateSummary(
        UpdateSessionSummaryRequest $request,
        Session $session,
        SessionSummaryService $summaryService,
    ): SessionResource {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        $updated = $summaryService->updateSummary($session, new SessionSummaryData(
            summary: is_string($validated['summary'] ?? null) ? $validated['summary'] : null,
            problemsEncountered: $this->extractStringList($validated['problems_encountered'] ?? []),
            decisionsTaken: $this->extractStringList($validated['decisions_taken'] ?? []),
            completedTasks: $this->extractStringList($validated['completed_tasks'] ?? []),
            remainingTasks: $this->extractStringList($validated['remaining_tasks'] ?? []),
            nextAction: is_string($validated['next_action'] ?? null) ? $validated['next_action'] : null,
        ));

        $updated->load('intervals')->loadCount('notes');

        return new SessionResource($updated);
    }

    /**
     * @return list<string>
     */
    private function extractStringList(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_filter($raw, static fn (mixed $item): bool => is_string($item)));
    }
}
