<?php

declare(strict_types=1);

namespace App\Domain\Memory\Models;

use App\Domain\Branches\Models\Branch;
use App\Domain\Memory\Enums\MemorySource;
use App\Domain\Memory\ValueObjects\BranchMemoryContent;
use Carbon\CarbonImmutable;
use Database\Factories\MemoryVersionFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $branch_id
 * @property int $version
 * @property array<string, mixed> $content
 * @property MemorySource $source
 * @property string|null $change_reason
 * @property string|null $created_by_agent
 * @property CarbonImmutable $created_at
 */
#[UseFactory(MemoryVersionFactory::class)]
class MemoryVersion extends Model
{
    /** @use HasFactory<MemoryVersionFactory> */
    use HasFactory;

    use HasUuids;

    public const null UPDATED_AT = null;

    protected $fillable = [
        'branch_id',
        'version',
        'content',
        'source',
        'change_reason',
        'created_by_agent',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'content' => 'array',
            'source' => MemorySource::class,
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function toMemoryContent(): BranchMemoryContent
    {
        return BranchMemoryContent::fromArray($this->content);
    }
}
