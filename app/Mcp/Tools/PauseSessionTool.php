<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Application\Sessions\Actions\PauseSession;
use App\Domain\Sessions\Models\Session;
use App\Mcp\Support\McpToolExecutor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('pause_session')]
#[Description('Pause an active development session while preserving active interval history.')]
final class PauseSessionTool extends Tool
{
    public function __construct(
        private readonly McpToolExecutor $executor,
        private readonly PauseSession $pauseSession,
    ) {}

    public function handle(Request $request): Response|ResponseFactory
    {
        $sessionId = $request->get('session_id');

        return $this->executor->executeTool(
            request: $request,
            toolName: 'pause_session',
            requiredAbility: 'write',
            operation: function () use ($request): Response|ResponseFactory {
                $validated = $request->validate([
                    'session_id' => ['required', 'uuid'],
                ]);

                $session = Session::query()->whereKey((string) $validated['session_id'])->first();

                if ($session === null) {
                    return Response::error('[SESSION_NOT_FOUND] The specified session was not found.');
                }

                $paused = $this->pauseSession->execute($session);

                return Response::structured([
                    'id' => $paused->id,
                    'status' => $paused->status->value,
                    'paused_at' => $paused->paused_at?->toIso8601String(),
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
        ];
    }
}
