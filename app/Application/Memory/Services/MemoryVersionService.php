<?php

declare(strict_types=1);

namespace App\Application\Memory\Services;

use App\Domain\Branches\Models\Branch;
use App\Domain\Memory\Enums\MemorySource;
use App\Domain\Memory\Exceptions\MemoryException;
use App\Domain\Memory\Models\MemoryVersion;
use App\Domain\Memory\ValueObjects\BranchMemoryContent;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;

final class MemoryVersionService
{
    public function getLatestVersion(Branch $branch): ?MemoryVersion
    {
        return MemoryVersion::query()
            ->where('branch_id', $branch->id)
            ->orderByDesc('version')
            ->first();
    }

    /**
     * @return Collection<int, MemoryVersion>
     */
    public function listVersions(Branch $branch): Collection
    {
        return MemoryVersion::query()
            ->where('branch_id', $branch->id)
            ->orderByDesc('version')
            ->get();
    }

    public function getVersion(Branch $branch, int $versionNumber): MemoryVersion
    {
        $memoryVersion = MemoryVersion::query()
            ->where('branch_id', $branch->id)
            ->where('version', $versionNumber)
            ->first();

        if ($memoryVersion === null) {
            throw MemoryException::versionNotFound($branch->id, $versionNumber);
        }

        return $memoryVersion;
    }

    public function appendVersion(
        Branch $branch,
        BranchMemoryContent $content,
        MemorySource $source,
        ?string $changeReason = null,
        ?string $createdByAgent = null,
        ?int $expectedVersion = null,
    ): MemoryVersion {
        $currentVersionNumber = (int) (MemoryVersion::query()
            ->where('branch_id', $branch->id)
            ->max('version') ?? 0);

        if ($expectedVersion !== null && $expectedVersion !== $currentVersionNumber) {
            throw MemoryException::versionConflict(
                branchId: $branch->id,
                expectedVersion: $expectedVersion,
                actualVersion: $currentVersionNumber,
            );
        }

        $nextVersionNumber = $currentVersionNumber + 1;

        try {
            return MemoryVersion::query()->create([
                'branch_id' => $branch->id,
                'version' => $nextVersionNumber,
                'content' => $content->toArray(),
                'source' => $source,
                'change_reason' => $changeReason !== null && trim($changeReason) !== '' ? trim($changeReason) : null,
                'created_by_agent' => $createdByAgent !== null && trim($createdByAgent) !== '' ? trim($createdByAgent) : null,
                'created_at' => CarbonImmutable::now(),
            ]);
        } catch (QueryException $exception) {
            $latestVersionNumber = (int) (MemoryVersion::query()
                ->where('branch_id', $branch->id)
                ->max('version') ?? $currentVersionNumber);

            throw MemoryException::versionConflict(
                branchId: $branch->id,
                expectedVersion: $expectedVersion ?? $currentVersionNumber,
                actualVersion: $latestVersionNumber,
                previous: $exception,
            );
        }
    }
}
