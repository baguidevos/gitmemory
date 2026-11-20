<?php

declare(strict_types=1);

namespace App\Domain\Events;

use App\Domain\Worktrees\Models\Worktree;
use Illuminate\Foundation\Events\Dispatchable;

final class WorktreeCreated
{
    use Dispatchable;

    public function __construct(
        public readonly Worktree $worktree,
    ) {}
}
