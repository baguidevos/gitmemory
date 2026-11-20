<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Resources;

use App\Domain\Proposals\Models\AiProposal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AiProposal
 */
final class AiProposalResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'agent_connection_id' => $this->agent_connection_id,
            'proposal_type' => $this->proposal_type->value,
            'title' => $this->title,
            'description' => $this->description,
            'status' => $this->status->value,
            'payload' => $this->payload,
            'context' => $this->context,
            'target_type' => $this->target_type->value,
            'target_id' => $this->target_id,
            'expected_version' => $this->expected_version,
            'expires_at' => $this->expires_at?->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'reviewed_by' => $this->reviewed_by,
            'applied_at' => $this->applied_at?->toIso8601String(),
            'applied_by' => $this->applied_by,
            'rejection_reason' => $this->rejection_reason,
            'application_error_code' => $this->application_error_code,
            'application_error_message' => $this->application_error_message,
            'events' => $this->whenLoaded('events', fn (): array => $this->events->map(static fn ($event): array => [
                'id' => $event->id,
                'event_type' => $event->event_type,
                'actor_type' => $event->actor_type,
                'actor_id' => $event->actor_id,
                'metadata' => $event->metadata,
                'created_at' => $event->created_at->toIso8601String(),
            ])->values()->all()),
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
