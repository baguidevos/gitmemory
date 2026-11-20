<?php

declare(strict_types=1);

namespace App\Domain\Events;

use App\Domain\Events\Models\GitEvent;
use Illuminate\Foundation\Events\Dispatchable;

final class GitEventReceived
{
    use Dispatchable;

    public function __construct(
        public readonly GitEvent $gitEvent,
    ) {}
}
