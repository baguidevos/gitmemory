<?php

declare(strict_types=1);

use App\Application\Sessions\Actions\CompleteSession;
use App\Application\Sessions\Actions\PauseSession;
use App\Application\Sessions\Actions\ResumeSession;
use App\Application\Sessions\Actions\StartSession;
use App\Application\Sessions\DTOs\SessionSummaryData;
use App\Application\Sessions\Services\SessionSummaryService;
use App\Domain\Branches\Models\Branch;
use App\Domain\Repositories\Models\Repository;
use App\Domain\Sessions\Enums\SessionErrorCode;
use App\Domain\Sessions\Enums\SessionStatus;
use App\Domain\Sessions\Exceptions\SessionException;
use App\Domain\Sessions\Models\Session;
use App\Domain\Worktrees\Models\Worktree;
use Carbon\CarbonImmutable;

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

it('starts, pauses, resumes, updates summary, and completes a session while preserving history', function (): void {
    $repository = Repository::factory()->create();
    $branch = Branch::factory()->for($repository)->create(['name' => 'feature/sessions']);
    $worktree = Worktree::factory()->for($repository)->for($branch)->primary()->create();

    $start = app(StartSession::class);
    $pause = app(PauseSession::class);
    $resume = app(ResumeSession::class);
    $complete = app(CompleteSession::class);
    $summaryService = app(SessionSummaryService::class);

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20T09:00:00Z'));
    $session = $start->execute($worktree, objective: 'Implémenter le cycle de vie des sessions');

    expect($session->status)->toBe(SessionStatus::Active)
        ->and($session->worktree_id)->toBe($worktree->id)
        ->and($session->branch_id)->toBe($branch->id)
        ->and($session->objective)->toBe('Implémenter le cycle de vie des sessions')
        ->and($session->intervals)->toHaveCount(1);

    // Pause
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20T09:30:00Z'));
    $paused = $pause->execute($session);

    expect($paused->status)->toBe(SessionStatus::Paused)
        ->and($paused->paused_at?->toIso8601String())->toBe('2026-11-20T09:30:00+00:00')
        ->and($paused->intervals->first()?->ended_at?->toIso8601String())->toBe('2026-11-20T09:30:00+00:00');

    // Double pause must fail
    try {
        $pause->execute($paused);
        $this->fail('Expected InvalidTransition on double pause.');
    } catch (SessionException $exception) {
        expect($exception->errorCode)->toBe(SessionErrorCode::InvalidTransition);
    }

    // Resume
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20T10:00:00Z'));
    $resumed = $resume->execute($paused);

    expect($resumed->status)->toBe(SessionStatus::Active)
        ->and($resumed->intervals)->toHaveCount(2)
        ->and($resumed->intervals->last()?->ended_at)->toBeNull();

    // Update structured summary
    $withSummary = $summaryService->updateSummary($resumed, new SessionSummaryData(
        summary: 'Cycle de vie implémenté avec intervalles de pause.',
        problemsEncountered: ['Conflit avec table sessions Laravel'],
        decisionsTaken: ['Utiliser la table development_sessions'],
        completedTasks: ['Migrations et modèles'],
        remainingTasks: ['Tests de reprise'],
        nextAction: 'Écrire les tests PrepareBranchResume',
    ));

    expect($withSummary->summary)->toBe('Cycle de vie implémenté avec intervalles de pause.')
        ->and($withSummary->summary_details['decisions_taken'])->toBe(['Utiliser la table development_sessions']);

    // Complete from active
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20T10:45:00Z'));
    $completed = $complete->execute(
        $withSummary,
        summary: 'Session clôturée proprement.',
        nextAction: 'Lancer PHPStan et Pint',
    );

    expect($completed->status)->toBe(SessionStatus::Completed)
        ->and($completed->ended_at?->toIso8601String())->toBe('2026-11-20T10:45:00+00:00')
        ->and($completed->summary)->toBe('Session clôturée proprement.')
        ->and($completed->next_action)->toBe('Lancer PHPStan et Pint')
        ->and($completed->intervals)->toHaveCount(2);

    // Completed session cannot be resumed
    try {
        $resume->execute($completed);
        $this->fail('Expected InvalidTransition when resuming a completed session.');
    } catch (SessionException $exception) {
        expect($exception->errorCode)->toBe(SessionErrorCode::InvalidTransition);
    }
});

it('enforces single active session per worktree, allows concurrent worktrees, and allows completing a paused session', function (): void {
    $repository = Repository::factory()->create();
    $branchA = Branch::factory()->for($repository)->create(['name' => 'feature/a']);
    $branchB = Branch::factory()->for($repository)->create(['name' => 'feature/b']);
    $worktreeA = Worktree::factory()->for($repository)->for($branchA)->primary()->create();
    $worktreeB = Worktree::factory()->for($repository)->for($branchB)->create();
    $detachedWorktree = Worktree::factory()->for($repository)->create(['branch_id' => null]);

    $start = app(StartSession::class);
    $pause = app(PauseSession::class);
    $complete = app(CompleteSession::class);

    // Worktree without branch must fail
    try {
        $start->execute($detachedWorktree);
        $this->fail('Expected InvalidWorktree when worktree has no branch.');
    } catch (SessionException $exception) {
        expect($exception->errorCode)->toBe(SessionErrorCode::InvalidWorktree);
    }

    $sessionA = $start->execute($worktreeA);

    // Second active session on same worktree must fail
    try {
        $start->execute($worktreeA);
        $this->fail('Expected ActiveSessionExists on same worktree.');
    } catch (SessionException $exception) {
        expect($exception->errorCode)->toBe(SessionErrorCode::ActiveSessionExists);
    }

    // Different worktree can have its own active session simultaneously
    $sessionB = $start->execute($worktreeB);
    expect($sessionB->status)->toBe(SessionStatus::Active);

    // Paused session on worktree A can be completed directly and does not block a new active session
    $pausedA = $pause->execute($sessionA);
    $secondSessionA = $start->execute($worktreeA, objective: 'Urgent hotfix');
    $completedPausedA = $complete->execute($pausedA, summary: 'Terminée depuis pause');

    expect($secondSessionA->status)->toBe(SessionStatus::Active)
        ->and($completedPausedA->status)->toBe(SessionStatus::Completed)
        ->and(Session::query()->where('worktree_id', $worktreeA->id)->count())->toBe(2);
});
