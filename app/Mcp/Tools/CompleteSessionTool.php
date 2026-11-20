<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Application\Sessions\Actions\CompleteSession;
use App\Application\Sessions\Services\SessionDurationService;
use App\Domain\Sessions\Models\Session;
use App\Mcp\Support\McpToolExecutor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('complete_session')]
#[Description('Complete an active or paused development session with an optional final summary and next action.')]
final class CompleteSessionTool extends Tool
{
    public function __construct(
        private readonly McpToolExecutor $executor,
        private readonly CompleteSession $completeSession,
        private readonly SessionDurationService $durationService,
    ) {}

    public function handle(Request $request): Response|ResponseFactory
    {
        $sessionId = $request->get('session_id');

        return $this->executor->executeTool(
            request: $request,
            toolName: 'complete_session',
            requiredAbility: 'write',
            operation: function () use ($request): Response|ResponseFactory {
                $validated = $request->validate([
                    'session_id' => ['required', 'uuid'],
                    'summary' => ['sometimes', 'nullable', 'string', 'max:20000'],
                    'next_action' => ['sometimes', 'nullable', 'string', 'max:2000'],
                ]);

                $session = Session::query()->whereKey((string) $validated['session_id'])->first();

                if ($session === null) {
                    return Response::error('[SESSION_NOT_FOUND] The specified session was not found.');
                }

                $completed = $this->completeSession->execute(
                    session: $session,
                    summary: isset($validated['summary']) && is_string($validated['summary']) ? $validated['summary'] : null,
                    nextAction: isset($validated['next_action']) && is_string($validated['next_action']) ? $validated['next_action'] : null,
                );

                return Response::structured([
                    'id' => $completed->id,
                    'status' => $completed->status->value,
                    'summary' => $completed->summary,
                    'next_action' => $completed->next_action,
                    'ended_at' => $completed->ended_at?->toIso8601String(),
                    'duration' => $this->durationService->calculate($completed)->toArray(),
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
            'summary' => $schema->string()->description('Optional final summary.'),
            'next_action' => $schema->string()->description('Optional explicit next action.'),
        ];
    }
}
