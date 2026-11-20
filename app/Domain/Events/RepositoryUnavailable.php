<?php

declare(strict_types=1);

namespace App\Domain\Events;

use App\Domain\Repositories\Models\Repository;
use Illuminate\Foundation\Events\Dispatchable;

final class RepositoryUnavailable
{
    use Dispatchable;

    public function __construct(
        public readonly Repository $repository,
    ) {}
}
