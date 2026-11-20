<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Application\Memory\Actions\AddBranchNote;
use App\Domain\Branches\Models\Branch;
use App\Domain\Memory\Enums\MemorySource;
use App\Domain\Notes\Enums\NoteType;
use App\Domain\Sessions\Models\Session;
use App\Mcp\Support\McpToolExecutor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('create_note')]
#[Description('Add an agent-attributed note to a branch, optionally linked to a development session.')]
final class CreateNoteTool extends Tool
{
    public function __construct(
        private readonly McpToolExecutor $executor,
        private readonly AddBranchNote $addBranchNote,
    ) {}

    public function handle(Request $request): Response|ResponseFactory
    {
        $branchId = $request->get('branch_id');

        return $this->executor->executeTool(
            request: $request,
            toolName: 'create_note',
            requiredAbility: 'write',
            operation: function () use ($request): Response|ResponseFactory {
                $validated = $request->validate([
                    'branch_id' => ['required', 'uuid'],
                    'content' => ['required', 'string', 'max:20000'],
                    'title' => ['sometimes', 'nullable', 'string', 'max:255'],
                    'type' => ['sometimes', 'string', Rule::enum(NoteType::class)],
                    'session_id' => ['sometimes', 'nullable', 'uuid'],
                ]);

                $branch = Branch::query()->whereKey((string) $validated['branch_id'])->first();

                if ($branch === null) {
                    return Response::error('[BRANCH_NOT_FOUND] The specified branch was not found.');
                }

                $session = isset($validated['session_id']) && is_string($validated['session_id'])
                    ? Session::query()->whereKey($validated['session_id'])->first()
                    : null;

                if (isset($validated['session_id']) && $session === null) {
                    return Response::error('[SESSION_NOT_FOUND] The specified session was not found.');
                }

                $note = $this->addBranchNote->execute(
                    branch: $branch,
                    content: is_string($validated['content']) ? $validated['content'] : '',
                    type: isset($validated['type']) && is_string($validated['type']) ? NoteType::from($validated['type']) : NoteType::General,
                    title: isset($validated['title']) && is_string($validated['title']) ? $validated['title'] : null,
                    source: MemorySource::Agent,
                    session: $session,
                );

                return Response::structured([
                    'id' => $note->id,
                    'branch_id' => $note->branch_id,
                    'session_id' => $note->session_id,
                    'title' => $note->title,
                    'type' => $note->type->value,
                    'source' => $note->source->value,
                    'created_at' => $note->created_at->toIso8601String(),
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
            'content' => $schema->string()->description('Note content.')->required(),
            'title' => $schema->string()->description('Optional short title.'),
            'type' => $schema->string()->enum(['observation', 'technical_decision', 'problem', 'solution', 'reminder', 'general'])->default('general'),
            'session_id' => $schema->string()->description('Optional session UUID on the same branch.'),
        ];
    }
}
