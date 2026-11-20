<?php

declare(strict_types=1);

namespace App\Domain\Events;

use App\Domain\Branches\Models\Branch;
use App\Domain\Commits\Models\Commit;
use Illuminate\Foundation\Events\Dispatchable;

final class CommitDetected
{
    use Dispatchable;

    public function __construct(
        public readonly Branch $branch,
        public readonly Commit $commit,
    ) {}
}
