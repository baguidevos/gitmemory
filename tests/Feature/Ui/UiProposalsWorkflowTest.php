<?php

declare(strict_types=1);

use App\Application\Memory\Actions\CreateBranchMemory;
use App\Application\Memory\Actions\UpdateBranchMemory;
use App\Application\Proposals\Actions\CreateAiProposal;
use App\Domain\Agents\Models\AgentConnection;
use App\Domain\Branches\Models\Branch;
use App\Domain\Memory\Enums\MemorySource;
use App\Domain\Projects\Models\Project;
use App\Domain\Proposals\Enums\AiProposalStatus;
use App\Domain\Proposals\Enums\AiProposalType;
use App\Domain\Proposals\Enums\ProposalTargetType;
use App\Domain\Proposals\ValueObjects\ProposalActor;
use App\Domain\Repositories\Models\Repository;
use App\Domain\Tasks\Models\Task;
use App\Livewire\Proposals\ProposalShow;
use App\Models\User;
use Livewire\Livewire;

it('allows authenticated human to inspect diff, approve, and apply a proposal via Livewire', function (): void {
    $user = User::factory()->create();
    $project = Project::factory()->create();
    $repository = Repository::factory()->for($project)->create();
    $branch = Branch::factory()->for($repository)->create();
    $agent = AgentConnection::factory()->create(['agent_key' => 'codex-agent']);

    $proposal = app(CreateAiProposal::class)->execute(
        type: AiProposalType::TaskCreate,
        title: 'Créer tâche de test UI',
        targetType: ProposalTargetType::Branch,
        targetId: $branch->id,
        payload: ['title' => 'Tâche validée depuis UI', 'priority' => 'high'],
        actor: ProposalActor::agent($agent->agent_key, $agent->id),
    );

    $this->actingAs($user);

    Livewire::test(ProposalShow::class, ['proposal' => $proposal])
        ->assertSee('Tâche validée depuis UI')
        ->call('approve')
        ->call('apply');

    $proposal->refresh();
    expect($proposal->status)->toBe(AiProposalStatus::Applied)
        ->and($proposal->reviewed_by)->toBe('web-user:'.$user->id)
        ->and($proposal->applied_by)->toBe('web-user:'.$user->id)
        ->and(Task::query()->where('branch_id', $branch->id)->where('title', 'Tâche validée depuis UI')->exists())->toBeTrue();
});

it('supports human rejection with reason and surfaces obsolescence conflicts in ProposalShow', function (): void {
    $user = User::factory()->create();
    $project = Project::factory()->create();
    $repository = Repository::factory()->for($project)->create();
    $branch = Branch::factory()->for($repository)->create();

    app(CreateBranchMemory::class)->execute(
        branch: $branch,
        content: ['objective' => 'Objectif initial v1'],
        source: MemorySource::Manual,
        changeReason: 'Init',
    );

    $proposalToReject = app(CreateAiProposal::class)->execute(
        type: AiProposalType::TaskCreate,
        title: 'Proposition rejetée',
        targetType: ProposalTargetType::Branch,
        targetId: $branch->id,
        payload: ['title' => 'À rejeter'],
        actor: ProposalActor::human('dev:local'),
    );

    $staleProposal = app(CreateAiProposal::class)->execute(
        type: AiProposalType::BranchMemoryUpdate,
        title: 'Proposition obsolète',
        targetType: ProposalTargetType::Branch,
        targetId: $branch->id,
        payload: ['objective' => 'Ancien contexte'],
        actor: ProposalActor::human('dev:local'),
    );

    app(UpdateBranchMemory::class)->execute(
        branch: $branch,
        content: ['objective' => 'Nouveau contexte v2'],
        source: MemorySource::Manual,
        changeReason: 'Update',
        expectedVersion: 1,
    );

    $this->actingAs($user);

    Livewire::test(ProposalShow::class, ['proposal' => $proposalToReject])
        ->set('rejectionReason', 'Non pertinent pour ce sprint')
        ->call('reject');

    expect($proposalToReject->refresh()->status)->toBe(AiProposalStatus::Rejected)
        ->and($proposalToReject->rejection_reason)->toBe('Non pertinent pour ce sprint');

    Livewire::test(ProposalShow::class, ['proposal' => $staleProposal])
        ->assertSee('Conflit / Obsolescence détectée')
        ->call('approve');

    expect($staleProposal->refresh()->status)->toBe(AiProposalStatus::Superseded);
});

it('forbids unauthenticated execution of sensitive Livewire proposal approval actions', function (): void {
    $project = Project::factory()->create();
    $repository = Repository::factory()->for($project)->create();
    $branch = Branch::factory()->for($repository)->create();

    $proposal = app(CreateAiProposal::class)->execute(
        type: AiProposalType::TaskCreate,
        title: 'Action sans auth',
        targetType: ProposalTargetType::Branch,
        targetId: $branch->id,
        payload: ['title' => 'Interdit'],
        actor: ProposalActor::human('dev:local'),
    );

    Livewire::test(ProposalShow::class, ['proposal' => $proposal])
        ->call('approve')
        ->assertForbidden();

    expect($proposal->refresh()->status)->toBe(AiProposalStatus::Pending);
});
