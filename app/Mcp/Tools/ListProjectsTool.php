<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Domain\Projects\Models\Project;
use App\Mcp\Support\McpToolExecutor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_projects')]
#[Description('List tracked Git Memory projects with their repositories and basic metadata.')]
#[IsReadOnly]
#[IsIdempotent]
final class ListProjectsTool extends Tool
{
    public function __construct(
        private readonly McpToolExecutor $executor,
    ) {}

    public function handle(Request $request): Response|ResponseFactory
    {
        return $this->executor->executeTool($request, 'list_projects', 'read', function () use ($request): ResponseFactory {
            $validated = $request->validate([
                'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            ]);

            $limit = isset($validated['limit']) && is_numeric($validated['limit']) ? (int) $validated['limit'] : 25;

            $projects = Project::query()
                ->with(['repositories:id,project_id,name,default_branch,is_available'])
                ->orderBy('name')
                ->limit($limit)
                ->get()
                ->map(static fn (Project $project): array => [
                    'id' => $project->id,
                    'name' => $project->name,
                    'slug' => $project->slug,
                    'status' => $project->status->value,
                    'repositories' => $project->repositories->map(static fn ($repo): array => [
                        'id' => $repo->id,
                        'name' => $repo->name,
                        'default_branch' => $repo->default_branch,
                        'is_available' => $repo->is_available,
                    ])->values()->all(),
                ])
                ->values()
                ->all();

            return Response::structured([
                'count' => count($projects),
                'projects' => $projects,
            ]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'limit' => $schema->integer()
                ->description('Maximum number of projects to return (1-50).')
                ->default(25),
        ];
    }
}
