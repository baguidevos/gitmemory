<?php

declare(strict_types=1);

namespace App\Application\Memory\Actions;

use App\Application\Memory\DTOs\BranchMemorySnapshot;
use App\Application\Memory\Services\BranchMemoryService;
use App\Domain\Branches\Models\Branch;
use App\Domain\Memory\Enums\MemorySource;
use App\Domain\Memory\ValueObjects\BranchMemoryContent;

final class UpdateBranchMemory
{
    public function __construct(
        private readonly BranchMemoryService $branchMemoryService,
    ) {}

    /**
     * @param  BranchMemoryContent|array<string, mixed>  $content
     */
    public function execute(
        Branch $branch,
        BranchMemoryContent|array $content,
        MemorySource $source = MemorySource::Manual,
        ?string $changeReason = null,
        ?string $createdByAgent = null,
        ?int $expectedVersion = null,
    ): BranchMemorySnapshot {
        $validatedContent = $content instanceof BranchMemoryContent
            ? $content
            : BranchMemoryContent::fromArray($content);

        return $this->branchMemoryService->updateMemory(
            branch: $branch,
            content: $validatedContent,
            source: $source,
            changeReason: $changeReason,
            createdByAgent: $createdByAgent,
            expectedVersion: $expectedVersion,
        );
    }
}
