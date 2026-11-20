<?php

declare(strict_types=1);

namespace App\Domain\Branches\Enums;

enum BranchPriority: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case Critical = 'critical';
}
