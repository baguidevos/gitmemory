<?php

declare(strict_types=1);

use App\Application\Projects\Services\ProjectDiscoveryService;
use App\Domain\Branches\Models\Branch;
use App\Domain\Events\Models\GitEvent;
use App\Domain\Memory\Enums\MemorySource;
use App\Domain\Notes\Models\Note;
use App\Domain\Projects\Models\Project;
use App\Domain\Repositories\Models\Repository;
use App\Domain\Sessions\Models\Session;
use App\Domain\Tasks\Models\Task;
use App\Domain\Worktrees\Models\Worktree;
use App\Mcp\Servers\GitMemoryServer;
use App\Mcp\Tools\CompleteSessionTool;
use App\Mcp\Tools\CreateNoteTool;
use App\Mcp\Tools\CreateTaskTool;
use App\Mcp\Tools\GetBranchMemoryTool;
use App\Mcp\Tools\ListBranchesTool;
use App\Mcp\Tools\ListGitEventsTool;
use App\Mcp\Tools\ListProjectsTool;
use App\Mcp\Tools\ListTasksTool;
use App\Mcp\Tools\PauseSessionTool;
use App\Mcp\Tools\PrepareBranchResumeTool;
use App\Mcp\Tools\ResumeSessionTool;
use App\Mcp\Tools\SearchMemoryTool;
use App\Mcp\Tools\StartSessionTool;
use App\Mcp\Tools\SyncRepositoryTool;
use App\Mcp\Tools\UpdateBranchMemoryTool;
use App\Mcp\Tools\UpdateSessionSummaryTool;
use App\Mcp\Tools\UpdateTaskTool;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Support\TemporaryGitRepository;

it('executes discovery, memory, task, note, session, resume, and git event MCP tools via business actions', function (): void {
    $user = User::factory()->create();
    Sanctum::actingAs($user, ['read', 'write', 'sync']);

    $project = Project::factory()->create(['name' => 'SmileStock']);
    $repository = Repository::factory()->for($project)->create(['name' => 'smilestock-api']);
    $branch = Branch::factory()->for($repository)->create(['name' => 'feature/mcp-tools']);
    $worktree = Worktree::factory()->for($repository)->for($branch)->primary()->create();
    GitEvent::factory()->for($repository)->create(['branch_id' => $branch->id]);

    GitMemoryServer::actingAs($user)->tool(ListProjectsTool::class)
        ->assertOk()
        ->assertSee('SmileStock');

    GitMemoryServer::actingAs($user)->tool(ListBranchesTool::class, ['repository_id' => $repository->id])
        ->assertOk()
        ->assertSee('feature/mcp-tools');

    // Memory create (v1), update (v2), and optimistic conflict check
    GitMemoryServer::actingAs($user)->tool(UpdateBranchMemoryTool::class, [
        'branch_id' => $branch->id,
        'expected_version' => 0,
        'objective' => 'Mémoire via MCP',
        'status' => 'in_progress',
        'next_action' => 'Tester les outils MCP',
    ])->assertOk()->assertSee('Mémoire via MCP');

    GitMemoryServer::actingAs($user)->tool(UpdateBranchMemoryTool::class, [
        'branch_id' => $branch->id,
        'expected_version' => 0,
        'objective' => 'Conflit attendu',
    ])->assertHasErrors()->assertSee('MEMORY_VERSION_CONFLICT');

    GitMemoryServer::actingAs($user)->tool(GetBranchMemoryTool::class, ['branch_id' => $branch->id])
        ->assertOk()
        ->assertSee('Mémoire via MCP');

    GitMemoryServer::actingAs($user)->tool(SearchMemoryTool::class, ['query' => 'MCP'])
        ->assertOk()
        ->assertSee($branch->id);

    // Tasks & Notes
    GitMemoryServer::actingAs($user)->tool(CreateTaskTool::class, [
        'branch_id' => $branch->id,
        'title' => 'Tâche créée par agent',
        'priority' => 'high',
    ])->assertOk();

    $task = Task::query()->where('branch_id', $branch->id)->firstOrFail();
    expect($task->source)->toBe(MemorySource::Agent);

    GitMemoryServer::actingAs($user)->tool(ListTasksTool::class, ['branch_id' => $branch->id])
        ->assertOk()
        ->assertSee('Tâche créée par agent');

    GitMemoryServer::actingAs($user)->tool(UpdateTaskTool::class, [
        'task_id' => $task->id,
        'status' => 'completed',
    ])->assertOk()->assertSee('completed');

    GitMemoryServer::actingAs($user)->tool(CreateNoteTool::class, [
        'branch_id' => $branch->id,
        'title' => 'Note agent',
        'content' => 'Observation technique importante.',
        'type' => 'observation',
    ])->assertOk();

    expect(Note::query()->where('branch_id', $branch->id)->firstOrFail()->source)->toBe(MemorySource::Agent);

    // Sessions lifecycle attributed to agent
    GitMemoryServer::actingAs($user)->tool(StartSessionTool::class, [
        'worktree_id' => $worktree->id,
        'objective' => 'Session démarrée par MCP',
    ])->assertOk()->assertSee('agent');

    $session = Session::query()->where('worktree_id', $worktree->id)->firstOrFail();
    expect($session->initiated_by)->toBe('agent')
        ->and($session->agent_connection_id)->not->toBeNull();

    GitMemoryServer::actingAs($user)->tool(PauseSessionTool::class, ['session_id' => $session->id])
        ->assertOk()->assertSee('paused');

    GitMemoryServer::actingAs($user)->tool(ResumeSessionTool::class, ['session_id' => $session->id])
        ->assertOk()->assertSee('active');

    GitMemoryServer::actingAs($user)->tool(UpdateSessionSummaryTool::class, [
        'session_id' => $session->id,
        'summary' => 'Résumé MCP structuré',
        'next_action' => 'Validation développeur',
    ])->assertOk()->assertSee('Résumé MCP structuré');

    GitMemoryServer::actingAs($user)->tool(CompleteSessionTool::class, [
        'session_id' => $session->id,
    ])->assertOk()->assertSee('completed');

    // Resume context & Git events
    GitMemoryServer::actingAs($user)->tool(PrepareBranchResumeTool::class, ['branch_id' => $branch->id])
        ->assertOk()
        ->assertSee('Validation développeur');

    GitMemoryServer::actingAs($user)->tool(ListGitEventsTool::class, ['repository_id' => $repository->id])
        ->assertOk()
        ->assertSee($repository->id);
});

it('synchronizes a real temporary git repository via sync_repository tool when authorized', function (): void {
    $user = User::factory()->create();
    Sanctum::actingAs($user, ['read', 'sync']);

    $temporaryRepo = TemporaryGitRepository::create('main');

    try {
        $temporaryRepo->commitFile('README.md', "# MCP Sync\n", 'Initial commit');
        $report = app(ProjectDiscoveryService::class)->discover($temporaryRepo->path);
        $repository = $report->branchReports[0]->repository;

        $temporaryRepo->createBranch('feature/mcp-synced');

        GitMemoryServer::actingAs($user)->tool(SyncRepositoryTool::class, [
            'repository_id' => $repository->id,
        ])
            ->assertOk()
            ->assertSee('"branches_created":1');
    } finally {
        $temporaryRepo->cleanup();
    }
});
