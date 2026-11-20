<?php

declare(strict_types=1);

namespace App\Domain\Events;

use App\Domain\Branches\Models\Branch;
use Illuminate\Foundation\Events\Dispatchable;

final class BranchCreated
{
    use Dispatchable;

    public function __construct(
        public readonly Branch $branch,
    ) {}
}
