<?php

declare(strict_types=1);

namespace App\Infrastructure\Watcher\DTOs;

use Carbon\CarbonImmutable;

final readonly class FilesystemChangeSignal
{
    public function __construct(
        public string $repositoryId,
        public string $repositoryPath,
        public string $changedRelativePath,
        public CarbonImmutable $occurredAt,
    ) {}
}
