<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Resources;

use App\Domain\Commits\Models\Commit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Commit
 */
final class CommitResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'repository_id' => $this->repository_id,
            'hash' => $this->hash,
            'short_hash' => $this->short_hash,
            'message' => $this->message,
            'author_name' => $this->author_name,
            'author_email' => $this->author_email,
            'committed_at' => $this->committed_at->toIso8601String(),
        ];
    }
}
