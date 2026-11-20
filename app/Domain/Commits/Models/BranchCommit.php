<?php

declare(strict_types=1);

namespace App\Domain\Commits\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property string $id
 * @property string $branch_id
 * @property string $commit_id
 * @property CarbonImmutable $observed_at
 */
class BranchCommit extends Pivot
{
    use HasUuids;

    protected $table = 'branch_commits';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'branch_id',
        'commit_id',
        'observed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'observed_at' => 'immutable_datetime',
        ];
    }
}
