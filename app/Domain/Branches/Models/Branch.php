<?php

declare(strict_types=1);

namespace App\Domain\Branches\Models;

use App\Domain\Branches\Enums\BranchPriority;
use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Repositories\Models\Repository;
use App\Domain\Worktrees\Models\Worktree;
use Carbon\CarbonImmutable;
use Database\Factories\BranchFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $repository_id
 * @property string $name
 * @property string|null $purpose
 * @property string|null $description
 * @property BranchStatus $status
 * @property BranchPriority|null $priority
 * @property CarbonImmutable $first_seen_at
 * @property CarbonImmutable $last_seen_at
 * @property CarbonImmutable|null $last_activity_at
 * @property string|null $head_commit
 * @property string|null $base_branch
 * @property bool $is_remote
 * @property bool $is_merged
 * @property CarbonImmutable|null $merged_at
 * @property CarbonImmutable|null $deleted_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[UseFactory(BranchFactory::class)]
class Branch extends Model
{
    /** @use HasFactory<BranchFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = [
        'repository_id',
        'name',
        'purpose',
        'description',
        'status',
        'priority',
        'first_seen_at',
        'last_seen_at',
        'last_activity_at',
        'head_commit',
        'base_branch',
        'is_remote',
        'is_merged',
        'merged_at',
        'deleted_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => BranchStatus::class,
            'priority' => BranchPriority::class,
            'first_seen_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
            'last_activity_at' => 'immutable_datetime',
            'is_remote' => 'boolean',
            'is_merged' => 'boolean',
            'merged_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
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
     * @return HasMany<Worktree, $this>
     */
    public function worktrees(): HasMany
    {
        return $this->hasMany(Worktree::class);
    }

    public function isDeleted(): bool
    {
        return $this->deleted_at !== null;
    }
}
