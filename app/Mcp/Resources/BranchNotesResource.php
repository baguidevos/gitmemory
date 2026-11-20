<?php

declare(strict_types=1);

namespace App\Mcp\Resources;

use App\Domain\Branches\Models\Branch;
use App\Mcp\Support\McpToolExecutor;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\MimeType;
use Laravel\Mcp\Server\Contracts\HasUriTemplate;
use Laravel\Mcp\Server\Resource;
use Laravel\Mcp\Support\UriTemplate;

#[Description('Read-only recent notes (up to 30) for a specific branch UUID.')]
#[MimeType('application/json')]
final class BranchNotesResource extends Resource implements HasUriTemplate
{
    public function __construct(
        private readonly McpToolExecutor $executor,
    ) {}

    public function uriTemplate(): UriTemplate
    {
        return new UriTemplate('git-memory://branches/{branch_id}/notes');
    }

    public function handle(Request $request): Response
    {
        $branchId = $request->get('branch_id');
        $uri = sprintf('git-memory://branches/%s/notes', is_string($branchId) ? $branchId : 'unknown');

        return $this->executor->executeResource(
            request: $request,
            resourceUri: $uri,
            operation: function () use ($branchId): Response {
                if (! is_string($branchId) || ! Str::isUuid($branchId)) {
                    return Response::error('[INVALID_URI] branch_id must be a valid UUID.');
                }

                $branch = Branch::query()->find($branchId);

                if ($branch === null) {
                    return Response::error('[BRANCH_NOT_FOUND] The requested branch was not found.');
                }

                $notes = $branch->notes()->limit(30)->get()->map(static fn ($note): array => [
                    'id' => $note->id,
                    'title' => $note->title,
                    'content' => $note->content,
                    'type' => $note->type->value,
                    'source' => $note->source->value,
                    'session_id' => $note->session_id,
                    'created_at' => $note->created_at->toIso8601String(),
                ])->values()->all();

                return Response::json([
                    'branch_id' => $branch->id,
                    'notes' => $notes,
                ]);
            },
            subjectType: 'branch',
            subjectId: is_string($branchId) && Str::isUuid($branchId) ? $branchId : null,
        );
    }
}
