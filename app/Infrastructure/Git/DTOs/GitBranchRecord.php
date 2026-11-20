<?php

declare(strict_types=1);

namespace App\Infrastructure\Git\DTOs;

use Carbon\CarbonImmutable;

final readonly class GitBranchRecord
{
    public function __construct(
        public string $name,
        public ?string $headCommit,
        public bool $isRemote,
        public bool $isMerged,
        public bool $isCurrent,
        public ?CarbonImmutable $lastCommitAt,
    ) {}
}
