<?php

declare(strict_types=1);

namespace App\Application\Sessions\Actions;

use App\Domain\Branches\Models\Branch;
use App\Domain\Sessions\Enums\SessionStatus;
use App\Domain\Sessions\Exceptions\SessionException;
use App\Domain\Sessions\Models\Session;
use App\Domain\Sessions\Models\SessionInterval;
use App\Domain\Worktrees\Models\Worktree;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class StartSession
{
    public function execute(
        Worktree $worktree,
        ?Branch $branch = null,
        ?string $objective = null,
    ): Session {
        $resolvedWorktree = Worktree::query()->with('branch')->find($worktree->id);

        if ($resolvedWorktree === null) {
            throw SessionException::invalidWorktree($worktree->id, 'The specified worktree does not exist.');
        }

        $resolvedBranch = $branch ?? $resolvedWorktree->branch;

        if ($resolvedBranch === null) {
            throw SessionException::invalidWorktree(
                $resolvedWorktree->id,
                'Cannot start a session because the worktree has no associated branch.',
            );
        }

        if ($resolvedBranch->repository_id !== $resolvedWorktree->repository_id) {
            throw SessionException::invalidWorktree(
                $resolvedWorktree->id,
                'The specified branch does not belong to the same repository as the worktree.',
            );
        }

        $normalizedObjective = $objective !== null && trim($objective) !== '' ? trim($objective) : null;
        $startedAt = CarbonImmutable::now();

        return DB::transaction(function () use ($resolvedWorktree, $resolvedBranch, $normalizedObjective, $startedAt): Session {
            $hasActiveSession = Session::query()
                ->where('worktree_id', $resolvedWorktree->id)
                ->where('status', SessionStatus::Active->value)
                ->exists();

            if ($hasActiveSession) {
                throw SessionException::activeSessionAlreadyExists($resolvedWorktree->id);
            }

            try {
                $session = Session::query()->create([
                    'worktree_id' => $resolvedWorktree->id,
                    'branch_id' => $resolvedBranch->id,
                    'status' => SessionStatus::Active,
                    'objective' => $normalizedObjective,
                    'started_at' => $startedAt,
                    'last_activity_at' => $startedAt,
                ]);
            } catch (QueryException $exception) {
                throw SessionException::activeSessionAlreadyExists($resolvedWorktree->id, $exception);
            }

            SessionInterval::query()->create([
                'session_id' => $session->id,
                'started_at' => $startedAt,
                'ended_at' => null,
            ]);

            return $session->load('intervals');
        });
    }
}
