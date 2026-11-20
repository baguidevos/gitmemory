<?php

declare(strict_types=1);

namespace App\Mcp\Support;

use App\Domain\Agents\Enums\AgentTransport;
use App\Domain\Agents\Models\AgentConnection;

final readonly class McpExecutionContext
{
    /**
     * @param  list<string>  $abilities
     */
    public function __construct(
        public AgentConnection $connection,
        public AgentTransport $transport,
        public array $abilities,
    ) {}

    public function can(string $ability): bool
    {
        return in_array('*', $this->abilities, true) || in_array($ability, $this->abilities, true);
    }
}
