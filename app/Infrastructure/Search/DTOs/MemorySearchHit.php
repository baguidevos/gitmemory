<?php

declare(strict_types=1);

namespace App\Infrastructure\Search\DTOs;

use App\Domain\Memory\Enums\SearchEntityType;

final readonly class MemorySearchHit
{
    public function __construct(
        public SearchEntityType $entityType,
        public string $entityId,
        public string $branchId,
        public string $branchName,
        public string $repositoryId,
        public string $title,
        public string $snippet,
        public float $rank,
    ) {}
}
