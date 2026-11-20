<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Controllers;

use App\Application\Memory\Services\MemorySearchService;
use App\Domain\Memory\Enums\SearchEntityType;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class SearchController extends Controller
{
    public function index(Request $request, MemorySearchService $searchService): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'max:200'],
            'entity_type' => ['sometimes', 'string', Rule::enum(SearchEntityType::class)],
            'branch_id' => ['sometimes', 'uuid'],
            'repository_id' => ['sometimes', 'uuid'],
            'include_deleted' => ['sometimes', 'boolean'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $entityType = isset($validated['entity_type']) && is_string($validated['entity_type'])
            ? SearchEntityType::from($validated['entity_type'])
            : null;

        $hits = $searchService->search(
            query: is_string($validated['q']) ? $validated['q'] : '',
            entityType: $entityType,
            branchId: isset($validated['branch_id']) && is_string($validated['branch_id']) ? $validated['branch_id'] : null,
            repositoryId: isset($validated['repository_id']) && is_string($validated['repository_id']) ? $validated['repository_id'] : null,
            includeDeletedBranches: (bool) ($validated['include_deleted'] ?? false),
            limit: isset($validated['limit']) && is_numeric($validated['limit']) ? (int) $validated['limit'] : 20,
        );

        $formatted = array_map(static fn ($hit): array => [
            'entity_type' => $hit->entityType->value,
            'entity_id' => $hit->entityId,
            'branch_id' => $hit->branchId,
            'branch_name' => $hit->branchName,
            'repository_id' => $hit->repositoryId,
            'title' => $hit->title,
            'snippet' => $hit->snippet,
            'rank' => $hit->rank,
        ], $hits);

        return response()->json([
            'data' => $formatted,
        ]);
    }
}
