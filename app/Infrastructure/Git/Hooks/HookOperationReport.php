<?php

declare(strict_types=1);

namespace App\Infrastructure\Git\Hooks;

final readonly class HookOperationReport
{
    /**
     * @param  list<string>  $installed
     * @param  list<string>  $preservedExisting
     * @param  list<string>  $removed
     * @param  list<string>  $restoredExisting
     * @param  list<string>  $skipped
     */
    public function __construct(
        public string $hooksDirectory,
        public array $installed = [],
        public array $preservedExisting = [],
        public array $removed = [],
        public array $restoredExisting = [],
        public array $skipped = [],
    ) {}
}
