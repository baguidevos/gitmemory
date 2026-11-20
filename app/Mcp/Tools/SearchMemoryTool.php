<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Application\Memory\Services\MemorySearchService;
use App\Domain\Memory\Enums\SearchEntityType;
use App\Mcp\Support\McpToolExecutor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('search_memory')]
#[Description('Full-text SQLite FTS5 search across branch memories, notes, and tasks.')]
#[IsReadOnly]
#[IsIdempotent]
final class SearchMemoryTool extends Tool
{
    public function __construct(
        private readonly McpToolExecutor $executor,
        private readonly MemorySearchService $searchService,
    ) {}

    public function handle(Request $request): Response|ResponseFactory
    {
        return $this->executor->executeTool($request, 'search_memory', 'read', function () use ($request): ResponseFactory {
            $validated = $request->validate([
                'query' => ['required', 'string', 'max:200'],
                'entity_type' => ['sometimes', 'string', Rule::enum(SearchEntityType::class)],
                'branch_id' => ['sometimes', 'uuid'],
                'repository_id' => ['sometimes', 'uuid'],
                'include_deleted' => ['sometimes', 'boolean'],
                'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            ]);

            $entityType = isset($validated['entity_type']) && is_string($validated['entity_type'])
                ? SearchEntityType::from($validated['entity_type'])
                : null;

            $hits = $this->searchService->search(
                query: is_string($validated['query']) ? $validated['query'] : '',
                entityType: $entityType,
                branchId: isset($validated['branch_id']) && is_string($validated['branch_id']) ? $validated['branch_id'] : null,
                repositoryId: isset($validated['repository_id']) && is_string($validated['repository_id']) ? $validated['repository_id'] : null,
                includeDeletedBranches: (bool) ($validated['include_deleted'] ?? false),
                limit: isset($validated['limit']) && is_numeric($validated['limit']) ? (int) $validated['limit'] : 20,
            );

            return Response::structured([
                'count' => count($hits),
                'hits' => array_map(static fn ($hit): array => [
                    'entity_type' => $hit->entityType->value,
                    'entity_id' => $hit->entityId,
                    'branch_id' => $hit->branchId,
                    'branch_name' => $hit->branchName,
                    'title' => $hit->title,
                    'snippet' => $hit->snippet,
                ], $hits),
            ]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Search query terms.')->required(),
            'entity_type' => $schema->string()->enum(['memory', 'note', 'task'])->description('Optional entity type filter.'),
            'branch_id' => $schema->string()->description('Optional branch UUID filter.'),
            'repository_id' => $schema->string()->description('Optional repository UUID filter.'),
            'include_deleted' => $schema->boolean()->description('Include deleted branches.')->default(false),
            'limit' => $schema->integer()->description('Maximum hits (1-50).')->default(20),
        ];
    }
}
