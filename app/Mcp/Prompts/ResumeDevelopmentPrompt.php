<?php

declare(strict_types=1);

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Prompts\Argument;

#[Name('resume_development')]
#[Description('Guide an AI coding agent to resume development cleanly on a Git Memory branch.')]
final class ResumeDevelopmentPrompt extends Prompt
{
    /**
     * @return list<Argument>
     */
    public function arguments(): array
    {
        return [
            new Argument(
                name: 'branch_id',
                description: 'UUID of the branch to resume.',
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
            'branch_id' => ['required', 'uuid'],
        ]);

        $branchId = (string) $validated['branch_id'];

        return [
            Response::text(
                'You are resuming development on a tracked Git Memory branch. Never confuse observed Git commits with human decisions or completed tasks.',
            )->asAssistant(),
            Response::text(<<<TEXT
Resume work on branch "{$branchId}" by following these steps:
1. Call `prepare_branch_resume` with branch_id "{$branchId}".
2. Read the durable branch memory, open tasks, recent notes, and last session summary.
3. Identify the explicit `next_action` (or flag clearly if none is defined).
4. Highlight any missing context or open questions.
5. Propose a concrete plan to the developer before making significant code changes.
TEXT),
        ];
    }
}
