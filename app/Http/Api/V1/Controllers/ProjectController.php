<?php

declare(strict_types=1);

namespace App\Http\Api\V1\Controllers;

use App\Domain\Projects\Models\Project;
use App\Http\Api\V1\Controllers\Concerns\ResolvesPagination;
use App\Http\Api\V1\Resources\ProjectResource;
use App\Http\Api\V1\Resources\RepositoryResource;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class ProjectController extends Controller
{
    use ResolvesPagination;

    public function index(Request $request): AnonymousResourceCollection
    {
        $projects = Project::query()
            ->withCount('repositories')
            ->orderBy('name')
            ->paginate($this->resolvePerPage($request));

        return ProjectResource::collection($projects);
    }

    public function show(Project $project): ProjectResource
    {
        $project->loadCount('repositories');

        return new ProjectResource($project);
    }

    public function repositories(Request $request, Project $project): AnonymousResourceCollection
    {
        $repositories = $project->repositories()
            ->withCount(['worktrees', 'branches'])
            ->orderBy('name')
            ->paginate($this->resolvePerPage($request));

        return RepositoryResource::collection($repositories);
    }
}
