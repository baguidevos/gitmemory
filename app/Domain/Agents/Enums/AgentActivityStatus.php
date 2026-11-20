<?php

declare(strict_types=1);

namespace App\Domain\Agents\Enums;

enum AgentActivityStatus: string
{
    case Success = 'success';
    case Failure = 'failure';
}
