<?php

declare(strict_types=1);

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Prompts\Argument;

#[Name('document_technical_decision')]
#[Description('Draft a structured technical decision record for developer validation before persisting to durable memory.')]
final class DocumentTechnicalDecisionPrompt extends Prompt
{
    /**
     * @return list<Argument>
     */
    public function arguments(): array
    {
        return [
            new Argument(
                name: 'branch_id',
                description: 'UUID of the branch where the decision applies.',
                required: true,
            ),
            new Argument(
                name: 'topic',
                description: 'Short topic of the technical decision.',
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
            'topic' => ['required', 'string', 'max:200'],
        ]);

        $branchId = (string) $validated['branch_id'];
        $topic = (string) $validated['topic'];

        return [
            Response::text(
                'Draft a concise technical decision record. Never persist a durable decision without explicit developer confirmation.',
            )->asAssistant(),
            Response::text(<<<TEXT
Draft a technical decision for branch "{$branchId}" about "{$topic}" covering:
1. Problem statement and context.
2. Options evaluated.
3. Chosen decision and rationale.
4. Consequences and trade-offs.
5. Rejected alternatives.

Present this draft to the developer for approval before calling `create_note` (type: technical_decision) or `update_branch_memory`.
TEXT),
        ];
    }
}
