<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Controllers;

use App\Application\Memory\Actions\CreateBranchMemory;
use App\Application\Memory\Actions\UpdateBranchMemory;
use App\Application\Memory\Services\BranchMemoryService;
use App\Application\Memory\Services\MemoryVersionService;
use App\Domain\Branches\Models\Branch;
use App\Domain\Memory\Enums\MemorySource;
use App\Http\Api\V1\Controllers\Concerns\ResolvesPagination;
use App\Http\Api\V1\Requests\UpdateBranchMemoryRequest;
use App\Http\Api\V1\Resources\MemoryVersionResource;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class BranchMemoryController extends Controller
{
    use ResolvesPagination;

    public function show(Branch $branch, BranchMemoryService $branchMemoryService): JsonResponse
    {
        $snapshot = $branchMemoryService->getCurrentMemory($branch);

        if ($snapshot === null) {
            return response()->json(['data' => null]);
        }

        return response()->json([
            'data' => [
                'id' => $snapshot->versionId,
                'branch_id' => $snapshot->branchId,
                'version' => $snapshot->version,
                'content' => $snapshot->content->toArray(),
                'source' => $snapshot->source->value,
                'change_reason' => $snapshot->changeReason,
                'created_by_agent' => $snapshot->createdByAgent,
                'created_at' => $snapshot->createdAt->toIso8601String(),
            ],
        ]);
    }

    public function update(
        UpdateBranchMemoryRequest $request,
        Branch $branch,
        BranchMemoryService $branchMemoryService,
        CreateBranchMemory $createBranchMemory,
        UpdateBranchMemory $updateBranchMemory,
    ): JsonResponse {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        $sourceValue = isset($validated['source']) && is_string($validated['source'])
            ? MemorySource::from($validated['source'])
            : MemorySource::Manual;

        $changeReason = isset($validated['change_reason']) && is_string($validated['change_reason'])
            ? $validated['change_reason']
            : null;

        $createdByAgent = isset($validated['created_by_agent']) && is_string($validated['created_by_agent'])
            ? $validated['created_by_agent']
            : null;

        $expectedVersion = isset($validated['expected_version']) && is_numeric($validated['expected_version'])
            ? (int) $validated['expected_version']
            : null;

        $contentPayload = array_diff_key(
            $validated,
            array_flip(['source', 'change_reason', 'created_by_agent', 'expected_version']),
        );

        $current = $branchMemoryService->getCurrentMemory($branch);

        if ($current === null && ($expectedVersion === null || $expectedVersion === 0)) {
            $snapshot = $createBranchMemory->execute(
                branch: $branch,
                content: $contentPayload,
                source: $sourceValue,
                changeReason: $changeReason ?? 'Initial branch memory via API',
                createdByAgent: $createdByAgent,
            );
        } else {
            $snapshot = $updateBranchMemory->execute(
                branch: $branch,
                content: $contentPayload,
                source: $sourceValue,
                changeReason: $changeReason,
                createdByAgent: $createdByAgent,
                expectedVersion: $expectedVersion,
            );
        }

        return response()->json([
            'data' => [
                'id' => $snapshot->versionId,
                'branch_id' => $snapshot->branchId,
                'version' => $snapshot->version,
                'content' => $snapshot->content->toArray(),
                'source' => $snapshot->source->value,
                'change_reason' => $snapshot->changeReason,
                'created_by_agent' => $snapshot->createdByAgent,
                'created_at' => $snapshot->createdAt->toIso8601String(),
            ],
        ]);
    }

    public function versions(
        Request $request,
        Branch $branch,
        MemoryVersionService $versionService,
    ): AnonymousResourceCollection {
        $versions = $branch->memoryVersions()
            ->paginate($this->resolvePerPage($request));

        return MemoryVersionResource::collection($versions);
    }
}
