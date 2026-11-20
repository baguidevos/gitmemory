<?php

declare(strict_types=1);

namespace App\Domain\Sessions\Enums;

enum SessionStatus: string
{
    case Active = 'active';
    case Paused = 'paused';
    case Completed = 'completed';
    case Interrupted = 'interrupted';

    public function canTransitionTo(self $target): bool
    {
        return match ($this) {
            self::Active => in_array($target, [self::Paused, self::Completed, self::Interrupted], true),
            self::Paused => in_array($target, [self::Active, self::Completed], true),
            self::Completed, self::Interrupted => false,
        };
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Completed, self::Interrupted], true);
    }
}
