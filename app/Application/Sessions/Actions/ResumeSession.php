<?php

declare(strict_types=1);

namespace App\Application\Sessions\Actions;

use App\Domain\Sessions\Enums\SessionStatus;
use App\Domain\Sessions\Exceptions\SessionException;
use App\Domain\Sessions\Models\Session;
use App\Domain\Sessions\Models\SessionInterval;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class ResumeSession
{
    public function execute(Session $session): Session
    {
        return DB::transaction(function () use ($session): Session {
            $freshSession = Session::query()->findOrFail($session->id);

            if (! $freshSession->status->canTransitionTo(SessionStatus::Active)) {
                throw SessionException::invalidTransition(
                    $freshSession->id,
                    $freshSession->status,
                    SessionStatus::Active,
                );
            }

            $hasOtherActive = Session::query()
                ->where('worktree_id', $freshSession->worktree_id)
                ->where('status', SessionStatus::Active->value)
                ->where('id', '!=', $freshSession->id)
                ->exists();

            if ($hasOtherActive) {
                throw SessionException::activeSessionAlreadyExists($freshSession->worktree_id);
            }

            $resumedAt = CarbonImmutable::now();

            try {
                $freshSession->forceFill([
                    'status' => SessionStatus::Active,
                    'last_activity_at' => $resumedAt,
                ])->save();
            } catch (QueryException $exception) {
                throw SessionException::activeSessionAlreadyExists($freshSession->worktree_id, $exception);
            }

            SessionInterval::query()->create([
                'session_id' => $freshSession->id,
                'started_at' => $resumedAt,
                'ended_at' => null,
            ]);

            return $freshSession->refresh()->load('intervals');
        });
    }
}
