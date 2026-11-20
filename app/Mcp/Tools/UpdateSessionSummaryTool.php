<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Application\Sessions\DTOs\SessionSummaryData;
use App\Application\Sessions\Services\SessionSummaryService;
use App\Domain\Sessions\Models\Session;
use App\Mcp\Support\McpToolExecutor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('update_session_summary')]
#[Description('Update the structured summary and next action of a development session.')]
final class UpdateSessionSummaryTool extends Tool
{
    public function __construct(
        private readonly McpToolExecutor $executor,
        private readonly SessionSummaryService $summaryService,
    ) {}

    public function handle(Request $request): Response|ResponseFactory
    {
        $sessionId = $request->get('session_id');

        return $this->executor->executeTool(
            request: $request,
            toolName: 'update_session_summary',
            requiredAbility: 'write',
            operation: function () use ($request): Response|ResponseFactory {
                $validated = $request->validate([
                    'session_id' => ['required', 'uuid'],
                    'summary' => ['sometimes', 'nullable', 'string', 'max:20000'],
                    'problems_encountered' => ['sometimes', 'array', 'max:50'],
                    'problems_encountered.*' => ['string', 'max:1000'],
                    'decisions_taken' => ['sometimes', 'array', 'max:50'],
                    'decisions_taken.*' => ['string', 'max:1000'],
                    'completed_tasks' => ['sometimes', 'array', 'max:50'],
                    'completed_tasks.*' => ['string', 'max:1000'],
                    'remaining_tasks' => ['sometimes', 'array', 'max:50'],
                    'remaining_tasks.*' => ['string', 'max:1000'],
                    'next_action' => ['sometimes', 'nullable', 'string', 'max:2000'],
                ]);

                $session = Session::query()->whereKey((string) $validated['session_id'])->first();

                if ($session === null) {
                    return Response::error('[SESSION_NOT_FOUND] The specified session was not found.');
                }

                $updated = $this->summaryService->updateSummary($session, new SessionSummaryData(
                    summary: isset($validated['summary']) && is_string($validated['summary']) ? $validated['summary'] : null,
                    problemsEncountered: $this->toStringList($validated['problems_encountered'] ?? []),
                    decisionsTaken: $this->toStringList($validated['decisions_taken'] ?? []),
                    completedTasks: $this->toStringList($validated['completed_tasks'] ?? []),
                    remainingTasks: $this->toStringList($validated['remaining_tasks'] ?? []),
                    nextAction: isset($validated['next_action']) && is_string($validated['next_action']) ? $validated['next_action'] : null,
                ));

                return Response::structured([
                    'id' => $updated->id,
                    'summary' => $updated->summary,
                    'summary_details' => $updated->summary_details,
                    'next_action' => $updated->next_action,
                ]);
            },
            subjectType: 'session',
            subjectId: is_string($sessionId) ? $sessionId : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'session_id' => $schema->string()->description('Target session UUID.')->required(),
            'summary' => $schema->string()->description('Session summary.'),
            'problems_encountered' => $schema->array()->items($schema->string()),
            'decisions_taken' => $schema->array()->items($schema->string()),
            'completed_tasks' => $schema->array()->items($schema->string()),
            'remaining_tasks' => $schema->array()->items($schema->string()),
            'next_action' => $schema->string()->description('Explicit next action.'),
        ];
    }

    /**
     * @return list<string>
     */
    private function toStringList(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_filter($raw, static fn (mixed $entry): bool => is_string($entry)));
    }
}
