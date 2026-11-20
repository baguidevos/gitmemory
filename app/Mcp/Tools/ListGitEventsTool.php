<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Domain\Events\Enums\GitEventType;
use App\Domain\Events\Models\GitEvent;
use App\Mcp\Support\McpToolExecutor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_git_events')]
#[Description('List observed technical Git events for a repository, worktree, or branch (read-only technical facts, not human decisions).')]
#[IsReadOnly]
#[IsIdempotent]
final class ListGitEventsTool extends Tool
{
    public function __construct(
        private readonly McpToolExecutor $executor,
    ) {}

    public function handle(Request $request): Response|ResponseFactory
    {
        return $this->executor->executeTool($request, 'list_git_events', 'read', function () use ($request): ResponseFactory {
            $validated = $request->validate([
                'repository_id' => ['sometimes', 'uuid'],
                'branch_id' => ['sometimes', 'uuid'],
                'event_type' => ['sometimes', 'string', Rule::enum(GitEventType::class)],
                'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            ]);

            $query = GitEvent::query()->orderByDesc('occurred_at');

            if (isset($validated['repository_id']) && is_string($validated['repository_id'])) {
                $query->where('repository_id', $validated['repository_id']);
            }

            if (isset($validated['branch_id']) && is_string($validated['branch_id'])) {
                $query->where('branch_id', $validated['branch_id']);
            }

            if (isset($validated['event_type']) && is_string($validated['event_type'])) {
                $query->where('event_type', $validated['event_type']);
            }

            $limit = isset($validated['limit']) && is_numeric($validated['limit']) ? (int) $validated['limit'] : 20;

            $events = $query->limit($limit)->get()->map(static fn (GitEvent $event): array => [
                'id' => $event->id,
                'repository_id' => $event->repository_id,
                'branch_id' => $event->branch_id,
                'event_type' => $event->event_type->value,
                'occurred_at' => $event->occurred_at->toIso8601String(),
                'processed_at' => $event->processed_at?->toIso8601String(),
            ])->values()->all();

            return Response::structured([
                'count' => count($events),
                'events' => $events,
            ]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'repository_id' => $schema->string()->description('Optional repository UUID filter.'),
            'branch_id' => $schema->string()->description('Optional branch UUID filter.'),
            'event_type' => $schema->string()->description('Optional GitEventType filter.'),
            'limit' => $schema->integer()->description('Maximum events (1-50).')->default(20),
        ];
    }
}
