<?php

declare(strict_types=1);

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Prompts\Argument;

#[Name('end_development_session')]
#[Description('Prepare a structured end-of-session summary and ask for human confirmation before finalizing.')]
final class EndDevelopmentSessionPrompt extends Prompt
{
    /**
     * @return list<Argument>
     */
    public function arguments(): array
    {
        return [
            new Argument(
                name: 'session_id',
                description: 'UUID of the active development session to close.',
                required: true,
            ),
        ];
    }

    /**
     * @return list<Response>
     */
    public function handle(Request $request): array
    {
        $validated = $request->validate([
            'session_id' => ['required', 'uuid'],
        ]);

        $sessionId = (string) $validated['session_id'];

        return [
            Response::text(
                'Help the developer close their session cleanly. Propose the summary and next action for human confirmation before finalizing.',
            )->asAssistant(),
            Response::text(<<<TEXT
Prepare to end development session "{$sessionId}":
1. Summarize what was actually accomplished during this session.
2. List tasks genuinely completed vs tasks still remaining.
3. Call out unresolved issues or technical risks.
4. Propose a clear, actionable `next_action`.
5. Ask the developer to validate before calling `update_session_summary` and `complete_session`.
TEXT),
        ];
    }
}
