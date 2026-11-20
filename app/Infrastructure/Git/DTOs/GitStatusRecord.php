<?php

declare(strict_types=1);

namespace App\Infrastructure\Git\DTOs;

final readonly class GitStatusRecord
{
    /**
     * @param  list<string>  $stagedFiles
     * @param  list<string>  $unstagedFiles
     * @param  list<string>  $untrackedFiles
     */
    public function __construct(
        public ?string $currentBranch,
        public bool $isClean,
        public array $stagedFiles,
        public array $unstagedFiles,
        public array $untrackedFiles,
    ) {}
}
