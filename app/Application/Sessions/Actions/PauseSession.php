<?php

declare(strict_types=1);

namespace App\Application\Sessions\Actions;

use App\Domain\Sessions\Enums\SessionStatus;
use App\Domain\Sessions\Exceptions\SessionException;
use App\Domain\Sessions\Models\Session;
use App\Domain\Sessions\Models\SessionInterval;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class PauseSession
{
    public function execute(Session $session): Session
    {
        return DB::transaction(function () use ($session): Session {
            $freshSession = Session::query()->findOrFail($session->id);

            if (! $freshSession->status->canTransitionTo(SessionStatus::Paused)) {
                throw SessionException::invalidTransition(
                    $freshSession->id,
                    $freshSession->status,
                    SessionStatus::Paused,
                );
            }

            $pausedAt = CarbonImmutable::now();

            SessionInterval::query()
                ->where('session_id', $freshSession->id)
                ->whereNull('ended_at')
                ->update(['ended_at' => $pausedAt]);

            $freshSession->forceFill([
                'status' => SessionStatus::Paused,
                'paused_at' => $pausedAt,
                'last_activity_at' => $pausedAt,
            ])->save();

            return $freshSession->refresh()->load('intervals');
        });
    }
}
