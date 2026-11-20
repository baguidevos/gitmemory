<?php

declare(strict_types=1);

use App\Application\Memory\Services\BranchMemoryService;
use App\Application\Proposals\Actions\ApplyAiProposal;
use App\Application\Proposals\Actions\ApproveAiProposal;
use App\Application\Proposals\Actions\CreateAiProposal;
use App\Application\Proposals\Actions\ExpireAiProposals;
use App\Application\Proposals\Actions\RejectAiProposal;
use App\Domain\Agents\Models\AgentConnection;
use App\Domain\Branches\Models\Branch;
use App\Domain\Projects\Models\Project;
use App\Domain\Proposals\Enums\AiProposalStatus;
use App\Domain\Proposals\Enums\AiProposalType;
use App\Domain\Proposals\Enums\ProposalErrorCode;
use App\Domain\Proposals\Enums\ProposalTargetType;
use App\Domain\Proposals\Exceptions\ProposalException;
use App\Domain\Proposals\ValueObjects\ProposalActor;
use App\Domain\Repositories\Models\Repository;
use App\Domain\Tasks\Models\Task;
use Carbon\CarbonImmutable;

it('creates a pending proposal without modifying business data and records an audit event', function (): void {
    $project = Project::factory()->create();
    $repository = Repository::factory()->for($project)->create();
    $branch = Branch::factory()->for($repository)->create(['name' => 'feature/proposals']);
    $agentConnection = AgentConnection::factory()->create(['agent_key' => 'claude-code-local']);

    $createProposal = app(CreateAiProposal::class);
    $proposal = $createProposal->execute(
        type: AiProposalType::TaskCreate,
        title: 'Ajouter les tests de concurrence',
        targetType: ProposalTargetType::Branch,
        targetId: $branch->id,
        payload: [
            'title' => 'Couvrir les conflits de version',
            'description' => 'Vérifier le passage en superseded.',
            'priority' => 'high',
        ],
        actor: ProposalActor::agent($agentConnection->agent_key, $agentConnection->id),
        description: 'Détecté lors de l’analyse du lot 07.',
        context: ['files' => ['app/Application/Proposals/Actions/ApplyAiProposal.php']],
    );

    expect($proposal->status)->toBe(AiProposalStatus::Pending)
        ->and($proposal->agent_connection_id)->toBe($agentConnection->id)
        ->and($proposal->payload['title'])->toBe('Couvrir les conflits de version')
        ->and($proposal->events)->toHaveCount(1)
        ->and($proposal->events->first()?->event_type)->toBe('created')
        ->and($proposal->events->first()?->actor_type)->toBe('agent')
        ->and(Task::query()->where('branch_id', $branch->id)->count())->toBe(0)
        ->and(app(BranchMemoryService::class)->getCurrentMemory($branch))->toBeNull();
});

it('rejects invalid payloads, mismatched target types, and unknown targets', function (): void {
    $project = Project::factory()->create();
    $repository = Repository::factory()->for($project)->create();
    $branch = Branch::factory()->for($repository)->create();
    $actor = ProposalActor::human('dev:local');
    $createProposal = app(CreateAiProposal::class);

    expect(fn () => $createProposal->execute(
        type: AiProposalType::TaskCreate,
        title: 'Clé inconnue',
        targetType: ProposalTargetType::Branch,
        targetId: $branch->id,
        payload: ['title' => 'Valide', 'unexpected_key' => true],
        actor: $actor,
    ))->toThrow(ProposalException::class);

    expect(fn () => $createProposal->execute(
        type: AiProposalType::TaskCreate,
        title: 'Mauvaise cible',
        targetType: ProposalTargetType::Task,
        targetId: $branch->id,
        payload: ['title' => 'Valide'],
        actor: $actor,
    ))->toThrow(ProposalException::class);

    expect(fn () => $createProposal->execute(
        type: AiProposalType::TaskCreate,
        title: 'Cible absente',
        targetType: ProposalTargetType::Branch,
        targetId: '01960000-0000-7000-8000-000000000999',
        payload: ['title' => 'Valide'],
        actor: $actor,
    ))->toThrow(ProposalException::class);
});

it('forbids agents from approving, rejecting, or applying proposals including self-approval', function (): void {
    $project = Project::factory()->create();
    $repository = Repository::factory()->for($project)->create();
    $branch = Branch::factory()->for($repository)->create();
    $agentConnection = AgentConnection::factory()->create(['agent_key' => 'cursor-agent']);
    $agentActor = ProposalActor::agent($agentConnection->agent_key, $agentConnection->id);

    $proposal = app(CreateAiProposal::class)->execute(
        type: AiProposalType::NoteCreate,
        title: 'Note proposée par agent',
        targetType: ProposalTargetType::Branch,
        targetId: $branch->id,
        payload: ['content' => 'Décision proposée'],
        actor: $agentActor,
    );

    try {
        app(ApproveAiProposal::class)->execute($proposal, $agentActor);
        $this->fail('Expected ProposalException for agent approval.');
    } catch (ProposalException $exception) {
        expect($exception->errorCode)->toBe(ProposalErrorCode::Unauthorized);
    }

    try {
        app(RejectAiProposal::class)->execute($proposal, $agentActor, 'auto-reject');
        $this->fail('Expected ProposalException for agent rejection.');
    } catch (ProposalException $exception) {
        expect($exception->errorCode)->toBe(ProposalErrorCode::Unauthorized);
    }

    // Even if a human approves, an agent still cannot apply it
    $approved = app(ApproveAiProposal::class)->execute($proposal, ProposalActor::human('human:alice'));

    try {
        app(ApplyAiProposal::class)->execute($approved, $agentActor);
        $this->fail('Expected ProposalException for agent application.');
    } catch (ProposalException $exception) {
        expect($exception->errorCode)->toBe(ProposalErrorCode::Unauthorized);
    }

    expect($proposal->refresh()->status)->toBe(AiProposalStatus::Approved);
});

it('supports human rejection with reason and prevents re-reviewing terminal proposals', function (): void {
    $project = Project::factory()->create();
    $repository = Repository::factory()->for($project)->create();
    $branch = Branch::factory()->for($repository)->create();
    $human = ProposalActor::human('human:reviewer');

    $proposal = app(CreateAiProposal::class)->execute(
        type: AiProposalType::TaskCreate,
        title: 'Tâche à rejeter',
        targetType: ProposalTargetType::Branch,
        targetId: $branch->id,
        payload: ['title' => 'Ne pas créer'],
        actor: $human,
    );

    $rejected = app(RejectAiProposal::class)->execute($proposal, $human, 'Hors périmètre du lot.');

    expect($rejected->status)->toBe(AiProposalStatus::Rejected)
        ->and($rejected->reviewed_by)->toBe('human:reviewer')
        ->and($rejected->reviewed_at)->not->toBeNull()
        ->and($rejected->rejection_reason)->toBe('Hors périmètre du lot.')
        ->and($rejected->events->pluck('event_type')->all())->toBe(['created', 'rejected']);

    try {
        app(ApproveAiProposal::class)->execute($rejected, $human);
        $this->fail('Expected ProposalException when approving a rejected proposal.');
    } catch (ProposalException $exception) {
        expect($exception->errorCode)->toBe(ProposalErrorCode::AlreadyReviewed);
    }
});

it('expires pending proposals past their TTL both on-demand and via batch expiration', function (): void {
    $project = Project::factory()->create();
    $repository = Repository::factory()->for($project)->create();
    $branch = Branch::factory()->for($repository)->create();
    $human = ProposalActor::human('human:reviewer');

    $expiredProposal = app(CreateAiProposal::class)->execute(
        type: AiProposalType::NoteCreate,
        title: 'Proposition expirée',
        targetType: ProposalTargetType::Branch,
        targetId: $branch->id,
        payload: ['content' => 'Trop tard'],
        actor: $human,
        expiresAt: CarbonImmutable::now()->subMinute(),
    );

    try {
        app(ApproveAiProposal::class)->execute($expiredProposal, $human);
        $this->fail('Expected ProposalException for expired proposal.');
    } catch (ProposalException $exception) {
        expect($exception->errorCode)->toBe(ProposalErrorCode::Expired);
    }

    expect($expiredProposal->refresh()->status)->toBe(AiProposalStatus::Expired);

    $batchExpiredProposal = app(CreateAiProposal::class)->execute(
        type: AiProposalType::NoteCreate,
        title: 'Proposition expirée batch',
        targetType: ProposalTargetType::Branch,
        targetId: $branch->id,
        payload: ['content' => 'Expirée par batch'],
        actor: $human,
        expiresAt: CarbonImmutable::now()->subHour(),
    );

    $count = app(ExpireAiProposals::class)->execute();

    expect($count)->toBe(1)
        ->and($batchExpiredProposal->refresh()->status)->toBe(AiProposalStatus::Expired);
});
