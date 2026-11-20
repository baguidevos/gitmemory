<?php

declare(strict_types=1);

namespace App\Application\Memory\Services;

use App\Application\Memory\DTOs\BranchMemorySnapshot;
use App\Domain\Branches\Models\Branch;
use App\Domain\Memory\Enums\MemorySource;
use App\Domain\Memory\Exceptions\MemoryException;
use App\Domain\Memory\Models\MemoryVersion;
use App\Domain\Memory\ValueObjects\BranchMemoryContent;
use Illuminate\Support\Facades\DB;

final class BranchMemoryService
{
    public function __construct(
        private readonly MemoryVersionService $versionService,
        private readonly MemorySearchService $searchService,
    ) {}

    public function getCurrentMemory(Branch $branch): ?BranchMemorySnapshot
    {
        $latestVersion = $this->versionService->getLatestVersion($branch);

        if ($latestVersion === null) {
            return null;
        }

        return $this->toSnapshot($latestVersion);
    }

    public function createInitialMemory(
        Branch $branch,
        BranchMemoryContent $content,
        MemorySource $source = MemorySource::Manual,
        ?string $changeReason = 'Initial branch memory',
        ?string $createdByAgent = null,
    ): BranchMemorySnapshot {
        return DB::transaction(function () use ($branch, $content, $source, $changeReason, $createdByAgent): BranchMemorySnapshot {
            if ($this->versionService->getLatestVersion($branch) !== null) {
                throw MemoryException::memoryAlreadyExists($branch->id);
            }

            $createdVersion = $this->versionService->appendVersion(
                branch: $branch,
                content: $content,
                source: $source,
                changeReason: $changeReason,
                createdByAgent: $createdByAgent,
                expectedVersion: 0,
            );

            $this->syncBranchSummary($branch, $content);
            $this->searchService->indexBranchMemory($branch, $createdVersion);

            return $this->toSnapshot($createdVersion);
        });
    }

    public function updateMemory(
        Branch $branch,
        BranchMemoryContent $content,
        MemorySource $source = MemorySource::Manual,
        ?string $changeReason = null,
        ?string $createdByAgent = null,
        ?int $expectedVersion = null,
    ): BranchMemorySnapshot {
        return DB::transaction(function () use (
            $branch,
            $content,
            $source,
            $changeReason,
            $createdByAgent,
            $expectedVersion,
        ): BranchMemorySnapshot {
            $latestVersion = $this->versionService->getLatestVersion($branch);

            if ($latestVersion === null) {
                throw MemoryException::memoryNotFound($branch->id);
            }

            $newVersion = $this->versionService->appendVersion(
                branch: $branch,
                content: $content,
                source: $source,
                changeReason: $changeReason,
                createdByAgent: $createdByAgent,
                expectedVersion: $expectedVersion,
            );

            $this->syncBranchSummary($branch, $content);
            $this->searchService->indexBranchMemory($branch, $newVersion);

            return $this->toSnapshot($newVersion);
        });
    }

    public function restoreVersion(
        Branch $branch,
        int $targetVersionNumber,
        MemorySource $source = MemorySource::Manual,
        ?string $reason = null,
        ?string $createdByAgent = null,
    ): BranchMemorySnapshot {
        return DB::transaction(function () use (
            $branch,
            $targetVersionNumber,
            $source,
            $reason,
            $createdByAgent,
        ): BranchMemorySnapshot {
            $targetVersion = $this->versionService->getVersion($branch, $targetVersionNumber);
            $restoredContent = $targetVersion->toMemoryContent();
            $changeReason = $reason !== null && trim($reason) !== ''
                ? trim($reason)
                : sprintf('Restored from version %d', $targetVersionNumber);

            $newVersion = $this->versionService->appendVersion(
                branch: $branch,
                content: $restoredContent,
                source: $source,
                changeReason: $changeReason,
                createdByAgent: $createdByAgent,
            );

            $this->syncBranchSummary($branch, $restoredContent);
            $this->searchService->indexBranchMemory($branch, $newVersion);

            return $this->toSnapshot($newVersion);
        });
    }

    private function syncBranchSummary(Branch $branch, BranchMemoryContent $content): void
    {
        $branch->forceFill([
            'purpose' => $content->objective,
            'description' => $content->description,
            'status' => $content->status,
        ])->save();
    }

    private function toSnapshot(MemoryVersion $memoryVersion): BranchMemorySnapshot
    {
        return new BranchMemorySnapshot(
            versionId: $memoryVersion->id,
            branchId: $memoryVersion->branch_id,
            version: $memoryVersion->version,
            content: $memoryVersion->toMemoryContent(),
            source: $memoryVersion->source,
            changeReason: $memoryVersion->change_reason,
            createdByAgent: $memoryVersion->created_by_agent,
            createdAt: $memoryVersion->created_at,
        );
    }
}
