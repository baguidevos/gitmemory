<?php

declare(strict_types=1);

namespace App\Application\Branches\DTOs;

use App\Domain\Repositories\Models\Repository;

final readonly class BranchDiscoveryReport
{
    public function __construct(
        public Repository $repository,
        public int $branchesCreated,
        public int $branchesUpdated,
        public int $branchesReactivated,
        public int $branchesMarkedDeleted,
        public int $worktreesSynced,
    ) {}
}
