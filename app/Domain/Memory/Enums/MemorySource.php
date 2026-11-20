<?php

declare(strict_types=1);

namespace App\Domain\Memory\Enums;

enum MemorySource: string
{
    case Manual = 'manual';
    case Ai = 'ai';
    case Agent = 'agent';
    case System = 'system';
    case GitAnalysis = 'git_analysis';
}
