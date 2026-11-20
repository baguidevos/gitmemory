<?php

declare(strict_types=1);

namespace App\Application\Commits\DTOs;

use App\Domain\Branches\Models\Branch;

final readonly class CommitSyncReport
{
    public function __construct(
        public Branch $branch,
        public int $commitsCreated,
        public int $commitsExisting,
        public int $linksCreated,
    ) {}
}
