<?php

declare(strict_types=1);

namespace App\Domain\Agents\Enums;

enum AgentTransport: string
{
    case Stdio = 'stdio';
    case StreamableHttp = 'streamable_http';
}
