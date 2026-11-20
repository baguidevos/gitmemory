<?php

declare(strict_types=1);

namespace App\Mcp\Resources;

use App\Domain\Projects\Models\Project;
use App\Mcp\Support\McpToolExecutor;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\MimeType;
use Laravel\Mcp\Server\Attributes\Uri;
use Laravel\Mcp\Server\Resource;

#[Description('Read-only JSON overview of tracked Git Memory projects and repositories.')]
#[Uri('git-memory://projects')]
#[MimeType('application/json')]
final class ProjectsListResource extends Resource
{
    public function __construct(
        private readonly McpToolExecutor $executor,
    ) {}

    public function handle(Request $request): Response
    {
        return $this->executor->executeResource($request, 'git-memory://projects', function (): Response {
            $projects = Project::query()
                ->with(['repositories:id,project_id,name,default_branch,is_available'])
                ->orderBy('name')
                ->limit(50)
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

            return Response::json([
                'projects' => $projects,
            ]);
        });
    }
}
