<?php

declare(strict_types=1);

namespace App\Application\Sessions\Actions;

use App\Domain\Sessions\Enums\SessionStatus;
use App\Domain\Sessions\Exceptions\SessionException;
use App\Domain\Sessions\Models\Session;
use App\Domain\Sessions\Models\SessionInterval;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class CompleteSession
{
    public function execute(
        Session $session,
        ?string $summary = null,
        ?string $nextAction = null,
    ): Session {
        return DB::transaction(function () use ($session, $summary, $nextAction): Session {
            $freshSession = Session::query()->findOrFail($session->id);

            if (! $freshSession->status->canTransitionTo(SessionStatus::Completed)) {
                throw SessionException::invalidTransition(
                    $freshSession->id,
                    $freshSession->status,
                    SessionStatus::Completed,
                );
            }

            $endedAt = CarbonImmutable::now();

            SessionInterval::query()
                ->where('session_id', $freshSession->id)
                ->whereNull('ended_at')
                ->update(['ended_at' => $endedAt]);

            $updates = [
                'status' => SessionStatus::Completed,
                'ended_at' => $endedAt,
                'last_activity_at' => $endedAt,
            ];

            if ($summary !== null && trim($summary) !== '') {
                $updates['summary'] = trim($summary);
            }

            if ($nextAction !== null && trim($nextAction) !== '') {
                $updates['next_action'] = trim($nextAction);
            }

            $freshSession->forceFill($updates)->save();

            return $freshSession->refresh()->load('intervals');
        });
    }
}
