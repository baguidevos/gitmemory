<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Resources;

use App\Domain\Events\Models\GitEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin GitEvent
 */
final class GitEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'repository_id' => $this->repository_id,
            'worktree_id' => $this->worktree_id,
            'branch_id' => $this->branch_id,
            'event_type' => $this->event_type->value,
            'source' => is_string($this->payload['source'] ?? null) ? $this->payload['source'] : null,
            'occurred_at' => $this->occurred_at->toIso8601String(),
            'processed_at' => $this->processed_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
