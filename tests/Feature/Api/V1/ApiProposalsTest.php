<?php

declare(strict_types=1);

use App\Domain\Branches\Models\Branch;
use App\Domain\Projects\Models\Project;
use App\Domain\Proposals\Enums\AiProposalStatus;
use App\Domain\Proposals\Models\AiProposal;
use App\Domain\Repositories\Models\Repository;
use App\Domain\Tasks\Models\Task;
use App\Models\User;

it('manages proposals via REST API v1 and separates write from approve abilities', function (): void {
    $user = User::factory()->create();
    $agentToken = $user->createToken('agent-rw', ['read', 'write'])->plainTextToken;
    $humanApproveToken = $user->createToken('human-approver', ['read', 'write', 'approve'])->plainTextToken;

    $project = Project::factory()->create();
    $repository = Repository::factory()->for($project)->create();
    $branch = Branch::factory()->for($repository)->create(['name' => 'feature/api-proposals']);

    // Unknown field is rejected strictly (422)
    $this->withToken($agentToken)
        ->postJson('/api/v1/proposals', [
            'proposal_type' => 'task_create',
            'title' => 'Tâche avec champ interdit',
            'target_type' => 'branch',
            'target_id' => $branch->id,
            'payload' => ['title' => 'Test'],
            'approved_by' => 'spoofed-human',
        ])
        ->assertUnprocessable();

    // Agent token with read+write can create a pending proposal
    $createResponse = $this->withToken($agentToken)
        ->postJson('/api/v1/proposals', [
            'proposal_type' => 'task_create',
            'title' => 'Créer tâche REST',
            'target_type' => 'branch',
            'target_id' => $branch->id,
            'payload' => ['title' => 'Tâche créée après validation', 'priority' => 'medium'],
        ])
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending');

    $proposalId = (string) $createResponse->json('data.id');
    expect(Task::query()->where('branch_id', $branch->id)->count())->toBe(0);

    // Listing & showing proposals with read token
    $this->withToken($agentToken)
        ->getJson('/api/v1/proposals?status=pending&target_id='.$branch->id)
        ->assertOk()
        ->assertJsonPath('data.0.id', $proposalId);

    $this->withToken($agentToken)
        ->getJson('/api/v1/proposals/'.$proposalId)
        ->assertOk()
        ->assertJsonPath('data.id', $proposalId)
        ->assertJsonCount(1, 'data.events');

    // Agent write-only token is strictly forbidden (403) on approve, reject, apply
    auth()->forgetGuards();
    $this->withToken($agentToken)
        ->postJson('/api/v1/proposals/'.$proposalId.'/approve')
        ->assertForbidden()
        ->assertJsonPath('error_code', 'API_FORBIDDEN_ABILITY');

    auth()->forgetGuards();
    $this->withToken($agentToken)
        ->postJson('/api/v1/proposals/'.$proposalId.'/reject', ['reason' => 'nope'])
        ->assertForbidden();

    auth()->forgetGuards();
    $this->withToken($agentToken)
        ->postJson('/api/v1/proposals/'.$proposalId.'/apply')
        ->assertForbidden();

    // Human token with dedicated "approve" ability can approve and apply
    auth()->forgetGuards();
    $this->withToken($humanApproveToken)
        ->postJson('/api/v1/proposals/'.$proposalId.'/approve')
        ->assertOk()
        ->assertJsonPath('data.status', 'approved');

    auth()->forgetGuards();
    $this->withToken($humanApproveToken)
        ->postJson('/api/v1/proposals/'.$proposalId.'/apply')
        ->assertOk()
        ->assertJsonPath('data.status', 'applied');

    expect(Task::query()->where('branch_id', $branch->id)->count())->toBe(1);

    // Second apply returns 409 Conflict
    auth()->forgetGuards();
    $this->withToken($humanApproveToken)
        ->postJson('/api/v1/proposals/'.$proposalId.'/apply')
        ->assertConflict()
        ->assertJsonPath('error_code', 'PROPOSAL_ALREADY_APPLIED');
});

it('supports local human CLI commands for listing, inspecting, approving, rejecting, applying, and expiring proposals', function (): void {
    $project = Project::factory()->create();
    $repository = Repository::factory()->for($project)->create();
    $branch = Branch::factory()->for($repository)->create();

    $proposalToApprove = AiProposal::factory()->create([
        'target_id' => $branch->id,
        'title' => 'CLI Approve Me',
        'payload' => ['title' => 'Tâche CLI'],
    ]);

    $proposalToReject = AiProposal::factory()->create([
        'target_id' => $branch->id,
        'title' => 'CLI Reject Me',
        'payload' => ['title' => 'Tâche rejetée'],
    ]);

    $this->artisan('git-memory:proposals:list', ['--status' => 'pending'])
        ->assertSuccessful()
        ->expectsOutputToContain('CLI Approve Me');

    $this->artisan('git-memory:proposals:show', ['proposal' => $proposalToApprove->id])
        ->assertSuccessful()
        ->expectsOutputToContain('CLI Approve Me');

    $this->artisan('git-memory:proposals:approve', [
        'proposal' => $proposalToApprove->id,
        '--apply' => true,
        '--yes' => true,
    ])->assertSuccessful();

    expect($proposalToApprove->refresh()->status)->toBe(AiProposalStatus::Applied)
        ->and(Task::query()->where('branch_id', $branch->id)->where('title', 'Tâche CLI')->exists())->toBeTrue();

    $this->artisan('git-memory:proposals:reject', [
        'proposal' => $proposalToReject->id,
        '--reason' => 'Doublon',
        '--yes' => true,
    ])->assertSuccessful();

    expect($proposalToReject->refresh()->status)->toBe(AiProposalStatus::Rejected)
        ->and($proposalToReject->rejection_reason)->toBe('Doublon');

    $this->artisan('git-memory:proposals:expire')
        ->assertSuccessful();
});
