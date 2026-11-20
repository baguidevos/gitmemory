<?php

declare(strict_types=1);

use App\Application\Memory\Actions\AddBranchNote;
use App\Application\Memory\Actions\CreateBranchMemory;
use App\Application\Memory\Actions\CreateBranchTask;
use App\Domain\Branches\Models\Branch;
use App\Domain\Projects\Models\Project;
use App\Domain\Repositories\Models\Repository;
use App\Mcp\Prompts\AnalyzeBranchPrompt;
use App\Mcp\Prompts\DocumentTechnicalDecisionPrompt;
use App\Mcp\Prompts\EndDevelopmentSessionPrompt;
use App\Mcp\Prompts\ResumeDevelopmentPrompt;
use App\Mcp\Resources\BranchMemoryResource;
use App\Mcp\Resources\BranchNotesResource;
use App\Mcp\Resources\BranchResumeContextResource;
use App\Mcp\Resources\BranchTasksResource;
use App\Mcp\Resources\ProjectsListResource;
use App\Mcp\Servers\GitMemoryServer;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

it('reads static and dynamic MCP resources and rejects invalid URIs or missing branches', function (): void {
    $user = User::factory()->create();
    Sanctum::actingAs($user, ['read']);

    $project = Project::factory()->create(['name' => 'Hubs Africa']);
    $repository = Repository::factory()->for($project)->create();
    $branch = Branch::factory()->for($repository)->create(['name' => 'feature/resources']);

    app(CreateBranchMemory::class)->execute($branch, ['objective' => 'Exposer les ressources MCP']);
    app(CreateBranchTask::class)->execute($branch, 'Vérifier les URI templates');
    app(AddBranchNote::class)->execute($branch, 'Note lue via Resource');

    GitMemoryServer::actingAs($user)->resource(ProjectsListResource::class)
        ->assertOk()
        ->assertSee('Hubs Africa');

    GitMemoryServer::actingAs($user)->resource(BranchMemoryResource::class, ['branch_id' => $branch->id])
        ->assertOk()
        ->assertSee('Exposer les ressources MCP');

    GitMemoryServer::actingAs($user)->resource(BranchTasksResource::class, ['branch_id' => $branch->id])
        ->assertOk()
        ->assertSee('Vérifier les URI templates');

    GitMemoryServer::actingAs($user)->resource(BranchNotesResource::class, ['branch_id' => $branch->id])
        ->assertOk()
        ->assertSee('Note lue via Resource');

    GitMemoryServer::actingAs($user)->resource(BranchResumeContextResource::class, ['branch_id' => $branch->id])
        ->assertOk()
        ->assertSee('feature/resources');

    // Invalid UUID and missing branch return clear errors
    GitMemoryServer::actingAs($user)->resource(BranchMemoryResource::class, ['branch_id' => 'not-a-uuid'])
        ->assertHasErrors()
        ->assertSee('INVALID_URI');

    GitMemoryServer::actingAs($user)->resource(BranchMemoryResource::class, ['branch_id' => (string) Str::uuid()])
        ->assertHasErrors()
        ->assertSee('BRANCH_NOT_FOUND');
});

it('renders all four reusable MCP prompts with validated arguments', function (): void {
    $branchId = (string) Str::uuid();
    $sessionId = (string) Str::uuid();

    GitMemoryServer::prompt(ResumeDevelopmentPrompt::class, ['branch_id' => $branchId])
        ->assertOk()
        ->assertSee('prepare_branch_resume')
        ->assertSee($branchId);

    GitMemoryServer::prompt(AnalyzeBranchPrompt::class, ['branch_id' => $branchId])
        ->assertOk()
        ->assertSee('list_git_events');

    GitMemoryServer::prompt(EndDevelopmentSessionPrompt::class, ['session_id' => $sessionId])
        ->assertOk()
        ->assertSee('complete_session');

    GitMemoryServer::prompt(DocumentTechnicalDecisionPrompt::class, [
        'branch_id' => $branchId,
        'topic' => 'SQLite WAL mode',
    ])
        ->assertOk()
        ->assertSee('SQLite WAL mode')
        ->assertSee('approval');
});
