<?php

declare(strict_types=1);

namespace App\Infrastructure\Search\Contracts;

use App\Domain\Memory\Enums\SearchEntityType;
use App\Infrastructure\Search\DTOs\MemorySearchHit;

interface MemorySearchIndexInterface
{
    public function upsert(
        SearchEntityType $entityType,
        string $entityId,
        string $branchId,
        string $repositoryId,
        string $title,
        string $body,
    ): void;

    public function delete(SearchEntityType $entityType, string $entityId): void;

    public function clear(): void;

    /**
     * @return list<MemorySearchHit>
     */
    public function search(
        string $query,
        ?SearchEntityType $entityType = null,
        ?string $branchId = null,
        ?string $repositoryId = null,
        bool $includeDeletedBranches = false,
        int $limit = 20,
    ): array;
}
