<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Agents\Enums\AgentTransport;
use App\Domain\Agents\Models\AgentConnection;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AgentConnection>
 */
class AgentConnectionFactory extends Factory
{
    protected $model = AgentConnection::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $now = CarbonImmutable::now();

        return [
            'agent_key' => 'agent-'.$this->faker->unique()->slug(2),
            'client_name' => $this->faker->randomElement(['Codex', 'Claude Code', 'Cursor']),
            'client_type' => 'mcp_client',
            'client_version' => '1.0.0',
            'transport' => AgentTransport::Stdio,
            'token_id' => null,
            'status' => 'active',
            'metadata' => null,
            'first_connected_at' => $now,
            'last_activity_at' => $now,
        ];
    }
}
