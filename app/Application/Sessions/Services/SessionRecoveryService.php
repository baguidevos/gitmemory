<?php

declare(strict_types=1);

namespace App\Application\Sessions\Services;

use App\Application\Sessions\DTOs\SessionRecoveryReport;
use App\Domain\Sessions\Enums\SessionStatus;
use App\Domain\Sessions\Models\Session;
use App\Domain\Sessions\Models\SessionInterval;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class SessionRecoveryService
{
    public function recoverStaleSessions(
        ?int $staleAfterMinutes = null,
        bool $dryRun = false,
        ?CarbonImmutable $referenceTime = null,
    ): SessionRecoveryReport {
        $configuredMinutes = config('git-memory.sessions.stale_after_minutes', 240);
        $thresholdMinutes = $staleAfterMinutes ?? (is_numeric($configuredMinutes) ? (int) $configuredMinutes : 240);
        $now = $referenceTime ?? CarbonImmutable::now();
        $cutoff = $now->subMinutes(max(1, $thresholdMinutes));

        $activeSessions = Session::query()
            ->where('status', SessionStatus::Active->value)
            ->get();

        $staleSessions = $activeSessions->filter(
            static fn (Session $session): bool => $session->last_activity_at->lessThanOrEqualTo($cutoff),
        );

        $interruptedIds = [];

        foreach ($staleSessions as $staleSession) {
            $interruptedIds[] = $staleSession->id;

            if ($dryRun) {
                continue;
            }

            DB::transaction(function () use ($staleSession): void {
                $freshSession = Session::query()->find($staleSession->id);

                if ($freshSession === null || $freshSession->status !== SessionStatus::Active) {
                    return;
                }

                $interruptedAt = $freshSession->last_activity_at;

                SessionInterval::query()
                    ->where('session_id', $freshSession->id)
                    ->whereNull('ended_at')
                    ->update(['ended_at' => $interruptedAt]);

                $freshSession->forceFill([
                    'status' => SessionStatus::Interrupted,
                    'ended_at' => $interruptedAt,
                ])->save();
            });
        }

        return new SessionRecoveryReport(
            inspectedActiveCount: $activeSessions->count(),
            interruptedSessionIds: $interruptedIds,
            wasDryRun: $dryRun,
        );
    }
}
