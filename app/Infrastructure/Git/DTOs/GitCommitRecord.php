<?php

declare(strict_types=1);

namespace App\Infrastructure\Git\DTOs;

use Carbon\CarbonImmutable;

final readonly class GitCommitRecord
{
    public function __construct(
        public string $hash,
        public string $shortHash,
        public string $message,
        public ?string $authorName,
        public ?string $authorEmail,
        public CarbonImmutable $committedAt,
    ) {}
}
