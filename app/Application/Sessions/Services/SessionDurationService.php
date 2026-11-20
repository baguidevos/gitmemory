<?php

declare(strict_types=1);

namespace App\Application\Sessions\Services;

use App\Application\Sessions\DTOs\SessionDuration;
use App\Domain\Sessions\Models\Session;
use Carbon\CarbonImmutable;

final class SessionDurationService
{
    public function calculate(Session $session, ?CarbonImmutable $referenceTime = null): SessionDuration
    {
        $now = $referenceTime ?? CarbonImmutable::now();
        $effectiveEnd = $session->ended_at ?? $now;

        $calendarSeconds = $effectiveEnd->greaterThan($session->started_at)
            ? (int) $session->started_at->diffInSeconds($effectiveEnd)
            : 0;

        $intervals = $session->relationLoaded('intervals')
            ? $session->intervals
            : $session->intervals()->get();

        if ($intervals->isEmpty()) {
            $fallbackEnd = $session->ended_at ?? $session->paused_at ?? $now;
            $fallbackActive = $fallbackEnd->greaterThan($session->started_at)
                ? (int) $session->started_at->diffInSeconds($fallbackEnd)
                : 0;

            return new SessionDuration(
                calendarSeconds: $calendarSeconds,
                activeSeconds: min($calendarSeconds, $fallbackActive),
                pausedSeconds: max(0, $calendarSeconds - $fallbackActive),
                intervalCount: 0,
            );
        }

        $activeSeconds = 0;

        foreach ($intervals as $interval) {
            $intervalEnd = $interval->ended_at ?? $effectiveEnd;

            if ($intervalEnd->greaterThan($interval->started_at)) {
                $activeSeconds += (int) $interval->started_at->diffInSeconds($intervalEnd);
            }
        }

        $boundedActive = min($calendarSeconds, max(0, $activeSeconds));

        return new SessionDuration(
            calendarSeconds: $calendarSeconds,
            activeSeconds: $boundedActive,
            pausedSeconds: max(0, $calendarSeconds - $boundedActive),
            intervalCount: $intervals->count(),
        );
    }
}
