<?php

declare(strict_types=1);

namespace App\Domain\Proposals\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $ai_proposal_id
 * @property string $event_type
 * @property string $actor_type
 * @property string|null $actor_id
 * @property array<string, mixed>|null $metadata
 * @property CarbonImmutable $created_at
 */
class AiProposalEvent extends Model
{
    use HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = [
        'ai_proposal_id',
        'event_type',
        'actor_type',
        'actor_id',
        'metadata',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<AiProposal, $this>
     */
    public function proposal(): BelongsTo
    {
        return $this->belongsTo(AiProposal::class, 'ai_proposal_id');
    }
}
