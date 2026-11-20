<?php

declare(strict_types=1);

namespace App\Domain\Events\Models;

use App\Domain\Branches\Models\Branch;
use App\Domain\Events\Enums\GitEventType;
use App\Domain\Repositories\Models\Repository;
use App\Domain\Worktrees\Models\Worktree;
use Carbon\CarbonImmutable;
use Database\Factories\GitEventFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $repository_id
 * @property string|null $worktree_id
 * @property string|null $branch_id
 * @property GitEventType $event_type
 * @property string $event_key
 * @property array<string, mixed> $payload
 * @property CarbonImmutable $occurred_at
 * @property CarbonImmutable|null $processed_at
 * @property CarbonImmutable $created_at
 */
#[UseFactory(GitEventFactory::class)]
class GitEvent extends Model
{
    /** @use HasFactory<GitEventFactory> */
    use HasFactory;

    use HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = [
        'repository_id',
        'worktree_id',
        'branch_id',
        'event_type',
        'event_key',
        'payload',
        'occurred_at',
        'processed_at',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event_type' => GitEventType::class,
            'payload' => 'array',
            'occurred_at' => 'immutable_datetime',
            'processed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Repository, $this>
     */
    public function repository(): BelongsTo
    {
        return $this->belongsTo(Repository::class);
    }

    /**
     * @return BelongsTo<Worktree, $this>
     */
    public function worktree(): BelongsTo
    {
        return $this->belongsTo(Worktree::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function isProcessed(): bool
    {
        return $this->processed_at !== null;
    }
}
