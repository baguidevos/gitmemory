<?php

declare(strict_types=1);

namespace App\Application\Sessions\DTOs;

final readonly class SessionDuration
{
    public function __construct(
        public int $calendarSeconds,
        public int $activeSeconds,
        public int $pausedSeconds,
        public int $intervalCount,
    ) {}

    /**
     * @return array<string, int>
     */
    public function toArray(): array
    {
        return [
            'calendar_seconds' => $this->calendarSeconds,
            'active_seconds' => $this->activeSeconds,
            'paused_seconds' => $this->pausedSeconds,
            'interval_count' => $this->intervalCount,
        ];
    }
}
