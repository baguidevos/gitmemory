<?php

declare(strict_types=1);

namespace App\Domain\Sessions\Models;

use App\Domain\Branches\Models\Branch;
use App\Domain\Notes\Models\Note;
use App\Domain\Sessions\Enums\SessionStatus;
use App\Domain\Worktrees\Models\Worktree;
use Carbon\CarbonImmutable;
use Database\Factories\SessionFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $worktree_id
 * @property string $branch_id
 * @property SessionStatus $status
 * @property string|null $objective
 * @property string|null $summary
 * @property array<string, mixed>|null $summary_details
 * @property string|null $next_action
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable $last_activity_at
 * @property CarbonImmutable|null $paused_at
 * @property CarbonImmutable|null $ended_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[UseFactory(SessionFactory::class)]
class Session extends Model
{
    /** @use HasFactory<SessionFactory> */
    use HasFactory;

    use HasUuids;

    protected $table = 'development_sessions';

    protected $fillable = [
        'worktree_id',
        'branch_id',
        'status',
        'initiated_by',
        'agent_connection_id',
        'objective',
        'summary',
        'summary_details',
        'next_action',
        'started_at',
        'last_activity_at',
        'paused_at',
        'ended_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SessionStatus::class,
            'summary_details' => 'array',
            'started_at' => 'immutable_datetime',
            'last_activity_at' => 'immutable_datetime',
            'paused_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
        ];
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

    /**
     * @return HasMany<SessionInterval, $this>
     */
    public function intervals(): HasMany
    {
        return $this->hasMany(SessionInterval::class, 'session_id')
            ->orderBy('started_at');
    }

    /**
     * @return HasMany<Note, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(Note::class, 'session_id')
            ->orderByDesc('created_at');
    }
}
