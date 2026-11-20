<?php

declare(strict_types=1);

namespace App\Domain\Agents\Models;

use App\Domain\Agents\Enums\AgentTransport;
use Carbon\CarbonImmutable;
use Database\Factories\AgentConnectionFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $agent_key
 * @property string $client_name
 * @property string $client_type
 * @property string|null $client_version
 * @property AgentTransport $transport
 * @property string|null $token_id
 * @property string $status
 * @property array<string, mixed>|null $metadata
 * @property CarbonImmutable $first_connected_at
 * @property CarbonImmutable $last_activity_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[UseFactory(AgentConnectionFactory::class)]
class AgentConnection extends Model
{
    /** @use HasFactory<AgentConnectionFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = [
        'agent_key',
        'client_name',
        'client_type',
        'client_version',
        'transport',
        'token_id',
        'status',
        'metadata',
        'first_connected_at',
        'last_activity_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'transport' => AgentTransport::class,
            'metadata' => 'array',
            'first_connected_at' => 'immutable_datetime',
            'last_activity_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<AgentActivityLog, $this>
     */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(AgentActivityLog::class, 'agent_connection_id')
            ->orderByDesc('created_at');
    }
}
