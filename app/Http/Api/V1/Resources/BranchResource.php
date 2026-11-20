<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Resources;

use App\Domain\Branches\Models\Branch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Branch
 */
final class BranchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'repository_id' => $this->repository_id,
            'name' => $this->name,
            'purpose' => $this->purpose,
            'description' => $this->description,
            'status' => $this->status->value,
            'priority' => $this->priority?->value,
            'head_commit' => $this->head_commit,
            'base_branch' => $this->base_branch,
            'is_remote' => $this->is_remote,
            'is_merged' => $this->is_merged,
            'first_seen_at' => $this->first_seen_at->toIso8601String(),
            'last_seen_at' => $this->last_seen_at->toIso8601String(),
            'last_activity_at' => $this->last_activity_at?->toIso8601String(),
            'merged_at' => $this->merged_at?->toIso8601String(),
            'deleted_at' => $this->deleted_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
