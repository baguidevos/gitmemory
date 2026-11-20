<?php

declare(strict_types=1);

namespace App\Infrastructure\Watcher\DTOs;

use App\Domain\Events\Enums\GitEventType;
use Carbon\CarbonImmutable;

final readonly class IncomingGitEvent
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $repositoryPath,
        public GitEventType $eventType,
        public string $source,
        public ?CarbonImmutable $occurredAt = null,
        public ?string $worktreePath = null,
        public ?string $branchName = null,
        public ?string $commitHash = null,
        public array $payload = [],
        public ?string $explicitEventKey = null,
    ) {}
}
