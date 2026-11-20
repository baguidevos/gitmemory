<?php

declare(strict_types=1);

namespace App\Infrastructure\Watcher\DTOs;

use App\Domain\Events\Models\GitEvent;

final readonly class CollectedEventResult
{
    public function __construct(
        public ?GitEvent $gitEvent,
        public bool $wasDuplicate = false,
        public ?string $ignoredReason = null,
    ) {}
}
