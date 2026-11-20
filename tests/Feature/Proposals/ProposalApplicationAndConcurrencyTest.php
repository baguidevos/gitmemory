<?php

declare(strict_types=1);

use App\Application\Memory\Actions\CreateBranchMemory;
use App\Application\Memory\Actions\UpdateBranchMemory;
use App\Application\Memory\Actions\UpdateBranchTask;
use App\Application\Memory\Services\BranchMemoryService;
use App\Application\Proposals\Actions\ApplyAiProposal;
use App\Application\Proposals\Actions\ApproveAiProposal;
use App\Application\Proposals\Actions\CreateAiProposal;
use App\Domain\Branches\Models\Branch;
use App\Domain\Memory\Enums\MemorySource;
use App\Domain\Notes\Enums\NoteType;
use App\Domain\Notes\Models\Note;
use App\Domain\Projects\Models\Project;
use App\Domain\Proposals\Enums\AiProposalStatus;
use App\Domain\Proposals\Enums\AiProposalType;
use App\Domain\Proposals\Enums\ProposalErrorCode;
use App\Domain\Proposals\Enums\ProposalTargetType;
use App\Domain\Proposals\Exceptions\ProposalException;
use App\Domain\Proposals\ValueObjects\ProposalActor;
use App\Domain\Repositories\Models\Repository;
use App\Domain\Sessions\Models\Session;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Tasks\Models\Task;
use App\Domain\Worktrees\Models\Worktree;

it('applies approved proposals across all 8 proposal types using existing business actions', function (): void {
    $project = Project::factory()->create();
    $repository = Repository::factory()->for($project)->create();
    $branch = Branch::factory()->for($repository)->create(['name' => 'feature/all-types']);
    $worktree = Worktree::factory()->for($repository)->for($branch)->primary()->create();
    $session = Session::factory()->for($worktree)->for($branch)->create();

    $human = ProposalActor::human('human:lead');
    $create = app(CreateAiProposal::class);
    $approve = app(ApproveAiProposal::class);
    $apply = app(ApplyAiProposal::class);

    // 1. branch_memory_update (initial version 0 -> 1)
    $memoryProposal = $create->execute(
        type: AiProposalType::BranchMemoryUpdate,
        title: 'Initialiser la mémoire',
        targetType: ProposalTargetType::Branch,
        targetId: $branch->id,
        payload: [
            'objective' => 'Mettre en place le workflow de propositions',
            'status' => 'in_progress',
            'change_reason' => 'Init via proposition',
        ],
        actor: $human,
    );
    $apply->execute($approve->execute($memoryProposal, $human), $human);

    $memoryV1 = app(BranchMemoryService::class)->getCurrentMemory($branch);
    expect($memoryV1)->not->toBeNull()
        ->and($memoryV1?->version)->toBe(1)
        ->and($memoryV1?->content->objective)->toBe('Mettre en place le workflow de propositions');

    // 2. next_action (version 1 -> 2, preserving objective)
    $nextActionProposal = $create->execute(
        type: AiProposalType::NextAction,
        title: 'Prochaine action',
        targetType: ProposalTargetType::Branch,
        targetId: $branch->id,
        payload: ['next_action' => 'Lancer PHPStan niveau 7'],
        actor: $human,
    );
    $apply->execute($approve->execute($nextActionProposal, $human), $human);

    $memoryV2 = app(BranchMemoryService::class)->getCurrentMemory($branch);
    expect($memoryV2?->version)->toBe(2)
        ->and($memoryV2?->content->objective)->toBe('Mettre en place le workflow de propositions')
        ->and($memoryV2?->content->nextAction)->toBe('Lancer PHPStan niveau 7');

    // 3. task_create
    $taskCreateProposal = $create->execute(
        type: AiProposalType::TaskCreate,
        title: 'Créer tâche API',
        targetType: ProposalTargetType::Branch,
        targetId: $branch->id,
        payload: ['title' => 'Tester les endpoints REST', 'priority' => 'high'],
        actor: $human,
    );
    $apply->execute($approve->execute($taskCreateProposal, $human), $human);

    $task = Task::query()->where('branch_id', $branch->id)->firstOrFail();
    expect($task->title)->toBe('Tester les endpoints REST')
        ->and($task->source)->toBe(MemorySource::Agent);

    // 4. task_update
    $taskUpdateProposal = $create->execute(
        type: AiProposalType::TaskUpdate,
        title: 'Clôturer la tâche',
        targetType: ProposalTargetType::Task,
        targetId: $task->id,
        payload: ['status' => 'completed'],
        actor: $human,
    );
    $apply->execute($approve->execute($taskUpdateProposal, $human), $human);
    expect($task->refresh()->status)->toBe(TaskStatus::Completed);

    // 5. note_create
    $noteCreateProposal = $create->execute(
        type: AiProposalType::NoteCreate,
        title: 'Ajouter une note',
        targetType: ProposalTargetType::Branch,
        targetId: $branch->id,
        payload: ['title' => 'Observation', 'content' => 'SQLite WAL actif.', 'type' => 'observation'],
        actor: $human,
    );
    $apply->execute($approve->execute($noteCreateProposal, $human), $human);

    $note = Note::query()->where('branch_id', $branch->id)->where('title', 'Observation')->firstOrFail();
    expect($note->content)->toBe('SQLite WAL actif.');

    // 6. note_update
    $noteUpdateProposal = $create->execute(
        type: AiProposalType::NoteUpdate,
        title: 'Compléter la note',
        targetType: ProposalTargetType::Note,
        targetId: $note->id,
        payload: ['content' => 'SQLite WAL + busy_timeout=5000 vérifiés.'],
        actor: $human,
    );
    $apply->execute($approve->execute($noteUpdateProposal, $human), $human);
    expect($note->refresh()->content)->toBe('SQLite WAL + busy_timeout=5000 vérifiés.');

    // 7. technical_decision
    $decisionProposal = $create->execute(
        type: AiProposalType::TechnicalDecision,
        title: 'Décision capacité approve',
        targetType: ProposalTargetType::Branch,
        targetId: $branch->id,
        payload: ['title' => 'Séparation Sanctum', 'content' => 'Capacité approve distincte de write.'],
        actor: $human,
    );
    $apply->execute($approve->execute($decisionProposal, $human), $human);

    $decisionNote = Note::query()
        ->where('branch_id', $branch->id)
        ->where('type', NoteType::TechnicalDecision->value)
        ->firstOrFail();
    expect($decisionNote->title)->toBe('Séparation Sanctum');

    // 8. session_summary_update
    $summaryProposal = $create->execute(
        type: AiProposalType::SessionSummaryUpdate,
        title: 'Résumer la session',
        targetType: ProposalTargetType::Session,
        targetId: $session->id,
        payload: [
            'summary' => 'Lot 07 implémenté.',
            'decisions_taken' => ['Capacité approve dédiée'],
            'next_action' => 'Valider le build final',
        ],
        actor: $human,
    );
    $apply->execute($approve->execute($summaryProposal, $human), $human);

    $session->refresh();
    expect($session->summary)->toBe('Lot 07 implémenté.')
        ->and($session->summary_details['decisions_taken'] ?? null)->toBe(['Capacité approve dédiée'])
        ->and($session->next_action)->toBe('Valider le build final');
});

it('enforces single application and blocks applying pending proposals', function (): void {
    $project = Project::factory()->create();
    $repository = Repository::factory()->for($project)->create();
    $branch = Branch::factory()->for($repository)->create();
    $human = ProposalActor::human('human:lead');

    $proposal = app(CreateAiProposal::class)->execute(
        type: AiProposalType::TaskCreate,
        title: 'Application unique',
        targetType: ProposalTargetType::Branch,
        targetId: $branch->id,
        payload: ['title' => 'Tâche unique'],
        actor: $human,
    );

    // Cannot apply while still pending
    try {
        app(ApplyAiProposal::class)->execute($proposal, $human);
        $this->fail('Expected ProposalException when applying pending proposal.');
    } catch (ProposalException $exception) {
        expect($exception->errorCode)->toBe(ProposalErrorCode::NotApproved);
    }

    $approved = app(ApproveAiProposal::class)->execute($proposal, $human);
    $applied = app(ApplyAiProposal::class)->execute($approved, $human);

    expect($applied->status)->toBe(AiProposalStatus::Applied)
        ->and($applied->applied_by)->toBe('human:lead')
        ->and(Task::query()->where('branch_id', $branch->id)->count())->toBe(1);

    // Second apply attempt must fail and never duplicate the task
    try {
        app(ApplyAiProposal::class)->execute($applied, $human);
        $this->fail('Expected ProposalException on duplicate apply.');
    } catch (ProposalException $exception) {
        expect($exception->errorCode)->toBe(ProposalErrorCode::AlreadyApplied);
    }

    expect(Task::query()->where('branch_id', $branch->id)->count())->toBe(1);
});

it('marks proposals as superseded when target branch memory or task diverged concurrently', function (): void {
    $project = Project::factory()->create();
    $repository = Repository::factory()->for($project)->create();
    $branch = Branch::factory()->for($repository)->create();
    $human = ProposalActor::human('human:lead');

    // Create initial memory v1
    app(CreateBranchMemory::class)->execute(
        branch: $branch,
        content: ['objective' => 'Version 1'],
        source: MemorySource::Manual,
        changeReason: 'Init',
    );

    // Proposal created against v1
    $memoryProposal = app(CreateAiProposal::class)->execute(
        type: AiProposalType::BranchMemoryUpdate,
        title: 'Mise à jour basée sur v1',
        targetType: ProposalTargetType::Branch,
        targetId: $branch->id,
        payload: ['objective' => 'Proposition v1->v2'],
        actor: $human,
    );

    $approvedMemoryProposal = app(ApproveAiProposal::class)->execute($memoryProposal, $human);

    // Concurrent human edit advances memory to v2 before apply
    app(UpdateBranchMemory::class)->execute(
        branch: $branch,
        content: ['objective' => 'Édition concurrente v2'],
        source: MemorySource::Manual,
        changeReason: 'Manual update',
        expectedVersion: 1,
    );

    try {
        app(ApplyAiProposal::class)->execute($approvedMemoryProposal, $human);
        $this->fail('Expected ProposalException on concurrent memory version drift.');
    } catch (ProposalException $exception) {
        expect($exception->errorCode)->toBe(ProposalErrorCode::Conflict);
    }

    expect($approvedMemoryProposal->refresh()->status)->toBe(AiProposalStatus::Superseded)
        ->and(app(BranchMemoryService::class)->getCurrentMemory($branch)?->content->objective)->toBe('Édition concurrente v2');

    // Task state hash drift check
    $task = Task::factory()->for($branch)->create(['title' => 'Avant conflit', 'status' => TaskStatus::Pending]);
    $taskProposal = app(CreateAiProposal::class)->execute(
        type: AiProposalType::TaskUpdate,
        title: 'Modifier tâche',
        targetType: ProposalTargetType::Task,
        targetId: $task->id,
        payload: ['status' => 'in_progress'],
        actor: $human,
    );

    app(UpdateBranchTask::class)->execute($task, title: 'Modifiée manuellement');

    try {
        app(ApproveAiProposal::class)->execute($taskProposal, $human);
        $this->fail('Expected ProposalException on task state hash drift.');
    } catch (ProposalException $exception) {
        expect($exception->errorCode)->toBe(ProposalErrorCode::Conflict);
    }

    expect($taskProposal->refresh()->status)->toBe(AiProposalStatus::Superseded);
});
