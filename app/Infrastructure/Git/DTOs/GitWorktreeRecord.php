<?php

declare(strict_types=1);

namespace App\Infrastructure\Git\DTOs;

final readonly class GitWorktreeRecord
{
    public function __construct(
        public string $path,
        public string $normalizedPath,
        public ?string $headCommit,
        public ?string $branchName,
        public bool $isPrimary,
        public bool $isDetached,
    ) {}
}
