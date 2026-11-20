<?php

declare(strict_types=1);

use App\Application\Memory\Actions\AddBranchNote;
use App\Application\Memory\Actions\UpdateBranchNote;
use App\Application\Sessions\Actions\PauseSession;
use App\Application\Sessions\Actions\StartSession;
use App\Application\Sessions\Services\SessionRecoveryService;
use App\Domain\Branches\Models\Branch;
use App\Domain\Notes\Enums\NoteType;
use App\Domain\Repositories\Models\Repository;
use App\Domain\Sessions\Enums\SessionStatus;
use App\Domain\Worktrees\Models\Worktree;
use Carbon\CarbonImmutable;

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

it('recovers stale active sessions prudently without touching recent or paused sessions, and is idempotent', function (): void {
    $repository = Repository::factory()->create();
    $branch = Branch::factory()->for($repository)->create();
    $worktreeStale = Worktree::factory()->for($repository)->for($branch)->create();
    $worktreeRecent = Worktree::factory()->for($repository)->for($branch)->create();
    $worktreePaused = Worktree::factory()->for($repository)->for($branch)->create();

    $start = app(StartSession::class);
    $pause = app(PauseSession::class);

    // 1. Stale session started 6 hours ago
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20T06:00:00Z'));
    $staleSession = $start->execute($worktreeStale, objective: 'Session abandonnée');

    // 2. Paused session started 6 hours ago -> MUST NOT be interrupted
    $pausedSession = $start->execute($worktreePaused, objective: 'Session volontairement en pause');
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20T06:30:00Z'));
    $pausedSession = $pause->execute($pausedSession);

    // 3. Recent active session started 30 minutes ago -> MUST NOT be interrupted
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20T11:30:00Z'));
    $recentSession = $start->execute($worktreeRecent, objective: 'Session récente');

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20T12:00:00Z'));

    // Dry run reports without mutating
    $dryReport = app(SessionRecoveryService::class)->recoverStaleSessions(staleAfterMinutes: 240, dryRun: true);
    expect($dryReport->interruptedSessionIds)->toBe([$staleSession->id])
        ->and($staleSession->refresh()->status)->toBe(SessionStatus::Active);

    // Real recovery via Artisan command
    $this->artisan('git-memory:sessions:recover', ['--stale-minutes' => '240'])
        ->expectsOutputToContain('1 marked as interrupted')
        ->assertExitCode(0);

    expect($staleSession->refresh()->status)->toBe(SessionStatus::Interrupted)
        ->and($staleSession->ended_at?->equalTo($staleSession->last_activity_at))->toBeTrue()
        ->and($staleSession->intervals()->whereNull('ended_at')->count())->toBe(0)
        ->and($recentSession->refresh()->status)->toBe(SessionStatus::Active)
        ->and($pausedSession->refresh()->status)->toBe(SessionStatus::Paused);

    // Idempotent second run
    $this->artisan('git-memory:sessions:recover', ['--stale-minutes' => '240'])
        ->expectsOutputToContain('0 marked as interrupted')
        ->assertExitCode(0);
});

it('associates notes optionally with sessions while preserving branch-only notes', function (): void {
    $repository = Repository::factory()->create();
    $branch = Branch::factory()->for($repository)->create();
    $worktree = Worktree::factory()->for($repository)->for($branch)->primary()->create();

    $session = app(StartSession::class)->execute($worktree, objective: 'Notes session');
    $addNote = app(AddBranchNote::class);
    $updateNote = app(UpdateBranchNote::class);

    $branchOnlyNote = $addNote->execute($branch, 'Note générale sur la branche');
    $sessionNote = $addNote->execute(
        branch: $branch,
        content: 'Note prise pendant la session active',
        type: NoteType::Observation,
        title: 'Observation',
        session: $session,
    );

    expect($branchOnlyNote->session_id)->toBeNull()
        ->and($sessionNote->session_id)->toBe($session->id)
        ->and($session->notes()->count())->toBe(1)
        ->and($sessionNote->session?->is($session))->toBeTrue();

    $detachedNote = $updateNote->execute($sessionNote, clearSession: true);
    expect($detachedNote->session_id)->toBeNull()
        ->and($branch->notes()->count())->toBe(2);
});
