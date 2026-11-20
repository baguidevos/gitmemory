<?php

declare(strict_types=1);

namespace App\Application\Projects\DTOs;

use App\Application\Branches\DTOs\BranchDiscoveryReport;
use App\Domain\Projects\Models\Project;

final readonly class ProjectDiscoveryReport
{
    /**
     * @param  list<BranchDiscoveryReport>  $branchReports
     */
    public function __construct(
        public Project $project,
        public bool $projectWasCreated,
        public int $repositoriesCreated,
        public int $repositoriesUpdated,
        public array $branchReports,
    ) {}
}
