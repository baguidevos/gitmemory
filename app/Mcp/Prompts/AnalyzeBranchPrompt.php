<?php

declare(strict_types=1);

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Prompts\Argument;

#[Name('analyze_branch')]
#[Description('Analyze the current state of a branch while separating observed Git facts from hypotheses.')]
final class AnalyzeBranchPrompt extends Prompt
{
    /**
     * @return list<Argument>
     */
    public function arguments(): array
    {
        return [
            new Argument(
                name: 'branch_id',
                description: 'UUID of the branch to analyze.',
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
                'Analyze branch state rigorously. Explicitly separate observed facts (Git commits, events, recorded notes/tasks) from interpretations or hypotheses.',
            )->asAssistant(),
            Response::text(<<<TEXT
Inspect branch "{$branchId}":
1. Call `prepare_branch_resume` and `list_git_events` for branch "{$branchId}".
2. Compare durable branch memory against open tasks, recent notes, commits, and previous sessions.
3. Summarize observed facts first, then list open risks, discrepancies, and suggested next steps.
TEXT),
        ];
    }
}
