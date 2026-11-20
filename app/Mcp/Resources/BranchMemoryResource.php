<?php

declare(strict_types=1);

namespace App\Mcp\Resources;

use App\Application\Memory\Services\BranchMemoryService;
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

#[Description('Read-only current versioned memory of a specific branch UUID.')]
#[MimeType('application/json')]
final class BranchMemoryResource extends Resource implements HasUriTemplate
{
    public function __construct(
        private readonly McpToolExecutor $executor,
        private readonly BranchMemoryService $branchMemoryService,
    ) {}

    public function uriTemplate(): UriTemplate
    {
        return new UriTemplate('git-memory://branches/{branch_id}/memory');
    }

    public function handle(Request $request): Response
    {
        $branchId = $request->get('branch_id');
        $uri = sprintf('git-memory://branches/%s/memory', is_string($branchId) ? $branchId : 'unknown');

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

                $snapshot = $this->branchMemoryService->getCurrentMemory($branch);

                return Response::json([
                    'branch_id' => $branch->id,
                    'memory' => $snapshot !== null ? [
                        'version' => $snapshot->version,
                        'source' => $snapshot->source->value,
                        'created_by_agent' => $snapshot->createdByAgent,
                        'content' => $snapshot->content->toArray(),
                    ] : null,
                ]);
            },
            subjectType: 'branch',
            subjectId: is_string($branchId) && Str::isUuid($branchId) ? $branchId : null,
        );
    }
}
