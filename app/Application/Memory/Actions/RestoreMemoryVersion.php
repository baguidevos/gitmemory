<?php

declare(strict_types=1);

namespace App\Application\Memory\Actions;

use App\Application\Memory\DTOs\BranchMemorySnapshot;
use App\Application\Memory\Services\BranchMemoryService;
use App\Domain\Branches\Models\Branch;
use App\Domain\Memory\Enums\MemorySource;

final class RestoreMemoryVersion
{
    public function __construct(
        private readonly BranchMemoryService $branchMemoryService,
    ) {}

    public function execute(
        Branch $branch,
        int $targetVersion,
        MemorySource $source = MemorySource::Manual,
        ?string $reason = null,
        ?string $createdByAgent = null,
    ): BranchMemorySnapshot {
        return $this->branchMemoryService->restoreVersion(
            branch: $branch,
            targetVersionNumber: $targetVersion,
            source: $source,
            reason: $reason,
            createdByAgent: $createdByAgent,
        );
    }
}
