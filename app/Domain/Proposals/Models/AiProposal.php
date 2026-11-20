<?php

declare(strict_types=1);

namespace App\Domain\Proposals\Models;

use App\Domain\Agents\Models\AgentConnection;
use App\Domain\Proposals\Enums\AiProposalStatus;
use App\Domain\Proposals\Enums\AiProposalType;
use App\Domain\Proposals\Enums\ProposalTargetType;
use Carbon\CarbonImmutable;
use Database\Factories\AiProposalFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string|null $agent_connection_id
 * @property AiProposalType $proposal_type
 * @property string $title
 * @property string|null $description
 * @property AiProposalStatus $status
 * @property array<string, mixed> $payload
 * @property array<string, mixed>|null $context
 * @property ProposalTargetType $target_type
 * @property string $target_id
 * @property int|null $expected_version
 * @property string|null $target_state_hash
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $reviewed_at
 * @property string|null $reviewed_by
 * @property CarbonImmutable|null $applied_at
 * @property string|null $applied_by
 * @property string|null $rejection_reason
 * @property string|null $application_error_code
 * @property string|null $application_error_message
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[UseFactory(AiProposalFactory::class)]
class AiProposal extends Model
{
    /** @use HasFactory<AiProposalFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = [
        'agent_connection_id',
        'proposal_type',
        'title',
        'description',
        'status',
        'payload',
        'context',
        'target_type',
        'target_id',
        'expected_version',
        'target_state_hash',
        'expires_at',
        'reviewed_at',
        'reviewed_by',
        'applied_at',
        'applied_by',
        'rejection_reason',
        'application_error_code',
        'application_error_message',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'proposal_type' => AiProposalType::class,
            'status' => AiProposalStatus::class,
            'payload' => 'array',
            'context' => 'array',
            'target_type' => ProposalTargetType::class,
            'expected_version' => 'integer',
            'expires_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
            'applied_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<AgentConnection, $this>
     */
    public function agentConnection(): BelongsTo
    {
        return $this->belongsTo(AgentConnection::class, 'agent_connection_id');
    }

    /**
     * @return HasMany<AiProposalEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(AiProposalEvent::class, 'ai_proposal_id')
            ->orderBy('created_at');
    }

    public function isExpired(?CarbonImmutable $referenceTime = null): bool
    {
        if ($this->expires_at === null) {
            return false;
        }

        return $this->expires_at->lessThanOrEqualTo($referenceTime ?? CarbonImmutable::now());
    }
}
