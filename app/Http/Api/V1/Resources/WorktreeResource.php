<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Resources;

use App\Domain\Worktrees\Models\Worktree;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Worktree
 */
final class WorktreeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'repository_id' => $this->repository_id,
            'branch_id' => $this->branch_id,
            'path' => $this->path,
            'head_commit' => $this->head_commit,
            'is_primary' => $this->is_primary,
            'last_scanned_at' => $this->last_scanned_at?->toIso8601String(),
            'branch' => new BranchResource($this->whenLoaded('branch')),
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
