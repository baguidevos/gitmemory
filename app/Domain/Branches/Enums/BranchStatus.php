<?php

declare(strict_types=1);

namespace App\Domain\Branches\Enums;

enum BranchStatus: string
{
    case Detected = 'detected';
    case Planned = 'planned';
    case InProgress = 'in_progress';
    case Paused = 'paused';
    case Completed = 'completed';
    case Merged = 'merged';
    case Abandoned = 'abandoned';
}
