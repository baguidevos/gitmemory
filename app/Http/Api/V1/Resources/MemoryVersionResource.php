<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Resources;

use App\Domain\Memory\Models\MemoryVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MemoryVersion
 */
final class MemoryVersionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'branch_id' => $this->branch_id,
            'version' => $this->version,
            'content' => $this->content,
            'source' => $this->source->value,
            'change_reason' => $this->change_reason,
            'created_by_agent' => $this->created_by_agent,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
