<?php

declare(strict_types=1);

namespace App\Domain\Worktrees\Models;

use App\Domain\Branches\Models\Branch;
use App\Domain\Repositories\Models\Repository;
use App\Domain\Sessions\Models\Session;
use Carbon\CarbonImmutable;
use Database\Factories\WorktreeFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $repository_id
 * @property string $path
 * @property string $normalized_path
 * @property string|null $branch_id
 * @property string|null $head_commit
 * @property bool $is_primary
 * @property CarbonImmutable|null $last_scanned_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[UseFactory(WorktreeFactory::class)]
class Worktree extends Model
{
    /** @use HasFactory<WorktreeFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = [
        'repository_id',
        'path',
        'normalized_path',
        'branch_id',
        'head_commit',
        'is_primary',
        'last_scanned_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'last_scanned_at' => 'immutable_datetime',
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
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return HasMany<Session, $this>
     */
    public function sessions(): HasMany
    {
        return $this->hasMany(Session::class, 'worktree_id')
            ->orderByDesc('started_at');
    }
}
