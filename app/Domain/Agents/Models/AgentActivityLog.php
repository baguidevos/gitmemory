<?php

declare(strict_types=1);

namespace App\Domain\Agents\Models;

use App\Domain\Agents\Enums\AgentActivityStatus;
use App\Domain\Agents\Enums\AgentActivityType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $agent_connection_id
 * @property AgentActivityType $activity_type
 * @property string $target_name
 * @property AgentActivityStatus $status
 * @property string|null $error_code
 * @property int $duration_ms
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property array<string, mixed>|null $metadata
 * @property CarbonImmutable $created_at
 */
class AgentActivityLog extends Model
{
    use HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = [
        'agent_connection_id',
        'activity_type',
        'target_name',
        'status',
        'error_code',
        'duration_ms',
        'subject_type',
        'subject_id',
        'metadata',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'activity_type' => AgentActivityType::class,
            'status' => AgentActivityStatus::class,
            'duration_ms' => 'integer',
            'metadata' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<AgentConnection, $this>
     */
    public function connection(): BelongsTo
    {
        return $this->belongsTo(AgentConnection::class, 'agent_connection_id');
    }
}
