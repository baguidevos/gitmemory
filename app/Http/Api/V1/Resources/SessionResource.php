<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Resources;

use App\Application\Sessions\Services\SessionDurationService;
use App\Domain\Sessions\Models\Session;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Session
 */
final class SessionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Session $sessionModel */
        $sessionModel = $this->resource;
        $duration = app(SessionDurationService::class)->calculate($sessionModel);

        return [
            'id' => $this->id,
            'worktree_id' => $this->worktree_id,
            'branch_id' => $this->branch_id,
            'status' => $this->status->value,
            'objective' => $this->objective,
            'summary' => $this->summary,
            'summary_details' => $this->summary_details,
            'next_action' => $this->next_action,
            'started_at' => $this->started_at->toIso8601String(),
            'last_activity_at' => $this->last_activity_at->toIso8601String(),
            'paused_at' => $this->paused_at?->toIso8601String(),
            'ended_at' => $this->ended_at?->toIso8601String(),
            'duration' => $duration->toArray(),
            'notes_count' => $this->whenCounted('notes'),
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
