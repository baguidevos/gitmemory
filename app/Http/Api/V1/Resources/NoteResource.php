<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Resources;

use App\Domain\Notes\Models\Note;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Note
 */
final class NoteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'branch_id' => $this->branch_id,
            'session_id' => $this->session_id,
            'title' => $this->title,
            'content' => $this->content,
            'type' => $this->type->value,
            'source' => $this->source->value,
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
