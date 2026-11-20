<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Application\Memory\Actions\CreateBranchMemory;
use App\Application\Memory\Actions\UpdateBranchMemory;
use App\Application\Memory\Services\BranchMemoryService;
use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
use App\Domain\Memory\Enums\MemorySource;
use App\Mcp\Support\McpExecutionContext;
use App\Mcp\Support\McpToolExecutor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('update_branch_memory')]
#[Description('Create or update versioned durable branch memory with optimistic concurrency control (expected_version). Never overwrites historical versions.')]
final class UpdateBranchMemoryTool extends Tool
{
    public function __construct(
        private readonly McpToolExecutor $executor,
        private readonly BranchMemoryService $branchMemoryService,
        private readonly CreateBranchMemory $createBranchMemory,
        private readonly UpdateBranchMemory $updateBranchMemory,
    ) {}

    public function handle(Request $request): Response|ResponseFactory
    {
        $branchId = $request->get('branch_id');

        return $this->executor->executeTool(
            request: $request,
            toolName: 'update_branch_memory',
            requiredAbility: 'write',
            operation: function (McpExecutionContext $context) use ($request): Response|ResponseFactory {
                if (config('git-memory.mcp.require_proposals_for_durable_writes', false) === true) {
                    return Response::error('[PROPOSAL_REQUIRED] Direct durable branch memory writes are disabled for MCP agents. Use create_proposal with proposal_type "branch_memory_update" instead.');
                }

                $validated = $request->validate([
                    'branch_id' => ['required', 'uuid'],
                    'objective' => ['sometimes', 'nullable', 'string', 'max:2000'],
                    'description' => ['sometimes', 'nullable', 'string', 'max:20000'],
                    'status' => ['sometimes', 'string', Rule::enum(BranchStatus::class)],
                    'current_state' => ['sometimes', 'nullable', 'string', 'max:10000'],
                    'completed_work' => ['sometimes', 'array', 'max:100'],
                    'completed_work.*' => ['string', 'max:1000'],
                    'technical_decisions' => ['sometimes', 'array', 'max:100'],
                    'technical_decisions.*' => ['string', 'max:1000'],
                    'known_issues' => ['sometimes', 'array', 'max:100'],
                    'known_issues.*' => ['string', 'max:1000'],
                    'remaining_work' => ['sometimes', 'array', 'max:100'],
                    'remaining_work.*' => ['string', 'max:1000'],
                    'next_action' => ['sometimes', 'nullable', 'string', 'max:2000'],
                    'change_reason' => ['sometimes', 'nullable', 'string', 'max:1000'],
                    'expected_version' => ['required', 'integer', 'min:0'],
                ]);

                $branch = Branch::query()->whereKey((string) $validated['branch_id'])->first();

                if ($branch === null) {
                    return Response::error('[BRANCH_NOT_FOUND] The specified branch was not found.');
                }

                $expectedVersion = (int) $validated['expected_version'];
                $changeReason = isset($validated['change_reason']) && is_string($validated['change_reason'])
                    ? $validated['change_reason']
                    : 'Updated via MCP agent';

                $contentPayload = array_diff_key(
                    $validated,
                    array_flip(['branch_id', 'change_reason', 'expected_version']),
                );

                $current = $this->branchMemoryService->getCurrentMemory($branch);

                if ($current === null && $expectedVersion === 0) {
                    $snapshot = $this->createBranchMemory->execute(
                        branch: $branch,
                        content: $contentPayload,
                        source: MemorySource::Agent,
                        changeReason: $changeReason,
                        createdByAgent: $context->connection->agent_key,
                    );
                } else {
                    $snapshot = $this->updateBranchMemory->execute(
                        branch: $branch,
                        content: $contentPayload,
                        source: MemorySource::Agent,
                        changeReason: $changeReason,
                        createdByAgent: $context->connection->agent_key,
                        expectedVersion: $expectedVersion,
                    );
                }

                return Response::structured([
                    'branch_id' => $branch->id,
                    'version' => $snapshot->version,
                    'source' => $snapshot->source->value,
                    'created_by_agent' => $snapshot->createdByAgent,
                    'content' => $snapshot->content->toArray(),
                ]);
            },
            subjectType: 'branch',
            subjectId: is_string($branchId) ? $branchId : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'branch_id' => $schema->string()->description('Target branch UUID.')->required(),
            'expected_version' => $schema->integer()->description('Expected current memory version (0 for initial creation).')->required(),
            'objective' => $schema->string()->description('Branch objective.'),
            'description' => $schema->string()->description('Functional and technical description.'),
            'status' => $schema->string()->enum(['detected', 'planned', 'in_progress', 'paused', 'completed', 'merged', 'abandoned']),
            'current_state' => $schema->string()->description('Current state summary.'),
            'completed_work' => $schema->array()->items($schema->string()),
            'technical_decisions' => $schema->array()->items($schema->string()),
            'known_issues' => $schema->array()->items($schema->string()),
            'remaining_work' => $schema->array()->items($schema->string()),
            'next_action' => $schema->string()->description('Explicit next action.'),
            'change_reason' => $schema->string()->description('Reason for this memory update.'),
        ];
    }
}
