<?php

declare(strict_types=1);

namespace App\Domain\Events;

use App\Domain\Branches\Models\Branch;
use App\Domain\Worktrees\Models\Worktree;
use Illuminate\Foundation\Events\Dispatchable;

final class BranchSwitched
{
    use Dispatchable;

    public function __construct(
        public readonly Worktree $worktree,
        public readonly ?Branch $previousBranch,
        public readonly Branch $currentBranch,
    ) {}
}
