<?php

declare(strict_types=1);

namespace App\Application\Sessions\DTOs;

final readonly class SessionRecoveryReport
{
    /**
     * @param  list<string>  $interruptedSessionIds
     */
    public function __construct(
        public int $inspectedActiveCount,
        public array $interruptedSessionIds,
        public bool $wasDryRun,
    ) {}
}
