<?php

declare(strict_types=1);

namespace App\Domain\Agents\Enums;

enum AgentActivityType: string
{
    case ToolCall = 'tool_call';
    case ResourceRead = 'resource_read';
    case PromptRequest = 'prompt_request';
}
