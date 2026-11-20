<?php

declare(strict_types=1);

use App\Application\Proposals\Actions\ApproveAiProposal;
use App\Domain\Agents\Models\AgentActivityLog;
use App\Domain\Branches\Models\Branch;
use App\Domain\Projects\Models\Project;
use App\Domain\Proposals\Enums\AiProposalStatus;
use App\Domain\Proposals\Models\AiProposal;
use App\Domain\Proposals\ValueObjects\ProposalActor;
use App\Domain\Repositories\Models\Repository;
use App\Domain\Tasks\Models\Task;
use App\Mcp\Servers\GitMemoryServer;
use App\Mcp\Tools\CreateProposalTool;
use App\Mcp\Tools\GetProposalStatusTool;
use App\Mcp\Tools\GetProposalTool;
use App\Mcp\Tools\ListProposalsTool;
use App\Mcp\Tools\UpdateBranchMemoryTool;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('allows MCP agents to submit and inspect proposals without mutating business entities or approving them', function (): void {
    $user = User::factory()->create();
    Sanctum::actingAs($user, ['read', 'write']);

    $project = Project::factory()->create();
    $repository = Repository::factory()->for($project)->create();
    $branch = Branch::factory()->for($repository)->create(['name' => 'feature/mcp-proposals']);

    GitMemoryServer::actingAs($user)->tool(CreateProposalTool::class, [
        'proposal_type' => 'task_create',
        'title' => 'Proposition MCP',
        'description' => 'Suggérée après analyse du code.',
        'target_type' => 'branch',
        'target_id' => $branch->id,
        'payload' => [
            'title' => 'Documenter la machine à états',
            'priority' => 'medium',
        ],
    ])->assertOk()->assertSee('pending');

    $proposal = AiProposal::query()->where('target_id', $branch->id)->firstOrFail();

    expect($proposal->status)->toBe(AiProposalStatus::Pending)
        ->and($proposal->agent_connection_id)->not->toBeNull()
        ->and(Task::query()->where('branch_id', $branch->id)->count())->toBe(0);

    // Activity log recorded
    expect(AgentActivityLog::query()->where('target_name', 'create_proposal')->where('status', 'success')->exists())->toBeTrue();

    // Agent can list, inspect, and check status
    GitMemoryServer::actingAs($user)->tool(ListProposalsTool::class, ['status' => 'pending'])
        ->assertOk()
        ->assertSee($proposal->id);

    GitMemoryServer::actingAs($user)->tool(GetProposalTool::class, ['proposal_id' => $proposal->id])
        ->assertOk()
        ->assertSee('Documenter la machine à états');

    GitMemoryServer::actingAs($user)->tool(GetProposalStatusTool::class, ['proposal_id' => $proposal->id])
        ->assertOk()
        ->assertSee('pending');

    // After human approves, MCP status reflects approved
    app(ApproveAiProposal::class)->execute($proposal, ProposalActor::human('human:dev'));

    GitMemoryServer::actingAs($user)->tool(GetProposalStatusTool::class, ['proposal_id' => $proposal->id])
        ->assertOk()
        ->assertSee('approved');
});

it('blocks direct branch memory writes via MCP when require_proposals_for_durable_writes is enabled', function (): void {
    $user = User::factory()->create();
    Sanctum::actingAs($user, ['read', 'write']);

    $project = Project::factory()->create();
    $repository = Repository::factory()->for($project)->create();
    $branch = Branch::factory()->for($repository)->create();

    config()->set('git-memory.mcp.require_proposals_for_durable_writes', true);

    GitMemoryServer::actingAs($user)->tool(UpdateBranchMemoryTool::class, [
        'branch_id' => $branch->id,
        'expected_version' => 0,
        'objective' => 'Écriture directe interdite',
    ])->assertHasErrors()->assertSee('PROPOSAL_REQUIRED');

    // Proposal creation still succeeds
    GitMemoryServer::actingAs($user)->tool(CreateProposalTool::class, [
        'proposal_type' => 'branch_memory_update',
        'title' => 'Proposition mémoire durable',
        'target_type' => 'branch',
        'target_id' => $branch->id,
        'payload' => ['objective' => 'Via proposition humaine'],
    ])->assertOk()->assertSee('pending');
});
