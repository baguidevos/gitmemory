<?php

declare(strict_types=1);

namespace App\Application\Memory\DTOs;

use App\Domain\Memory\Enums\MemorySource;
use App\Domain\Memory\ValueObjects\BranchMemoryContent;
use Carbon\CarbonImmutable;

final readonly class BranchMemorySnapshot
{
    public function __construct(
        public string $versionId,
        public string $branchId,
        public int $version,
        public BranchMemoryContent $content,
        public MemorySource $source,
        public ?string $changeReason,
        public ?string $createdByAgent,
        public CarbonImmutable $createdAt,
    ) {}
}
