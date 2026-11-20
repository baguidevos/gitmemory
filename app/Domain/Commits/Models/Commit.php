<?php

declare(strict_types=1);

namespace App\Domain\Commits\Models;

use App\Domain\Branches\Models\Branch;
use App\Domain\Repositories\Models\Repository;
use Carbon\CarbonImmutable;
use Database\Factories\CommitFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property string $id
 * @property string $repository_id
 * @property string $hash
 * @property string $short_hash
 * @property string $message
 * @property string|null $author_name
 * @property string|null $author_email
 * @property CarbonImmutable $committed_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[UseFactory(CommitFactory::class)]
class Commit extends Model
{
    /** @use HasFactory<CommitFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = [
        'repository_id',
        'hash',
        'short_hash',
        'message',
        'author_name',
        'author_email',
        'committed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'committed_at' => 'immutable_datetime',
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
     * @return BelongsToMany<Branch, $this, BranchCommit>
     */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'branch_commits')
            ->using(BranchCommit::class)
            ->withPivot(['id', 'observed_at']);
    }
}
