<?php

declare(strict_types=1);

namespace App\Infrastructure\Watcher\Contracts;

interface GitEventSourceInterface
{
    public function name(): string;

    public function start(): void;

    public function stop(): void;
}
