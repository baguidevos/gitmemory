<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Resources;

use App\Domain\Repositories\Models\Repository;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Repository
 */
final class RepositoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'name' => $this->name,
            'path' => $this->path,
            'default_branch' => $this->default_branch,
            'remote_url' => $this->remote_url,
            'is_available' => $this->is_available,
            'last_scanned_at' => $this->last_scanned_at?->toIso8601String(),
            'project' => new ProjectResource($this->whenLoaded('project')),
            'worktrees_count' => $this->whenCounted('worktrees'),
            'branches_count' => $this->whenCounted('branches'),
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
