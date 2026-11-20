<?php

declare(strict_types=1);

namespace App\Domain\Repositories\Models;

use App\Domain\Branches\Models\Branch;
use App\Domain\Commits\Models\Commit;
use App\Domain\Events\Models\GitEvent;
use App\Domain\Projects\Models\Project;
use App\Domain\Worktrees\Models\Worktree;
use Carbon\CarbonImmutable;
use Database\Factories\RepositoryFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $project_id
 * @property string $name
 * @property string $path
 * @property string $normalized_path
 * @property string|null $git_directory
 * @property string|null $default_branch
 * @property string|null $remote_url
 * @property CarbonImmutable|null $last_scanned_at
 * @property bool $is_available
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[UseFactory(RepositoryFactory::class)]
class Repository extends Model
{
    /** @use HasFactory<RepositoryFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = [
        'project_id',
        'name',
        'path',
        'normalized_path',
        'git_directory',
        'default_branch',
        'remote_url',
        'last_scanned_at',
        'is_available',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_scanned_at' => 'immutable_datetime',
            'is_available' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return HasMany<Branch, $this>
     */
    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    /**
     * @return HasMany<Worktree, $this>
     */
    public function worktrees(): HasMany
    {
        return $this->hasMany(Worktree::class);
    }

    /**
     * @return HasMany<Commit, $this>
     */
    public function commits(): HasMany
    {
        return $this->hasMany(Commit::class)
            ->orderByDesc('committed_at');
    }

    /**
     * @return HasMany<GitEvent, $this>
     */
    public function gitEvents(): HasMany
    {
        return $this->hasMany(GitEvent::class)
            ->orderByDesc('occurred_at');
    }
}
