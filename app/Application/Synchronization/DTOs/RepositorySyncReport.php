<?php

declare(strict_types=1);

namespace App\Application\Synchronization\DTOs;

use App\Application\Branches\DTOs\BranchDiscoveryReport;
use App\Application\Commits\DTOs\CommitSyncReport;
use App\Domain\Repositories\Models\Repository;

final readonly class RepositorySyncReport
{
    /**
     * @param  list<CommitSyncReport>  $commitReports
     */
    public function __construct(
        public Repository $repository,
        public string $mode,
        public bool $wasAvailable,
        public bool $wasSkippedDueToLock = false,
        public ?BranchDiscoveryReport $branchReport = null,
        public array $commitReports = [],
    ) {}
}
