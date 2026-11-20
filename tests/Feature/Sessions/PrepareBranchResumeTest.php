<?php

declare(strict_types=1);

use App\Application\Memory\Actions\AddBranchNote;
use App\Application\Memory\Actions\CreateBranchMemory;
use App\Application\Memory\Actions\CreateBranchTask;
use App\Application\Sessions\Actions\CompleteSession;
use App\Application\Sessions\Actions\PauseSession;
use App\Application\Sessions\Actions\PrepareBranchResume;
use App\Application\Sessions\Actions\ResumeSession;
use App\Application\Sessions\Actions\StartSession;
use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
use App\Domain\Commits\Models\BranchCommit;
use App\Domain\Commits\Models\Commit;
use App\Domain\Events\Enums\GitEventType;
use App\Domain\Events\Models\GitEvent;
use App\Domain\Notes\Enums\NoteType;
use App\Domain\Projects\Models\Project;
use App\Domain\Repositories\Models\Repository;
use App\Domain\Worktrees\Models\Worktree;
use Carbon\CarbonImmutable;

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

it('builds a complete structured resume context with memory, tasks, notes, commits, git events, and last session', function (): void {
    $project = Project::factory()->create(['name' => 'SmileStock']);
    $repository = Repository::factory()->for($project)->create(['name' => 'smilestock-api']);
    $branch = Branch::factory()->for($repository)->create(['name' => 'feature/payment-integration']);
    $worktree = Worktree::factory()->for($repository)->for($branch)->primary()->create();

    app(CreateBranchMemory::class)->execute($branch, [
        'objective' => 'Gérer les paiements partiels',
        'description' => 'Versements multiples et calcul du solde.',
        'status' => BranchStatus::InProgress->value,
        'technical_decisions' => ['Montants stockés en centimes'],
        'next_action' => 'Fallback memory next action',
    ]);

    app(CreateBranchTask::class)->execute($branch, 'Valider le montant versé');

    $commit = Commit::factory()->for($repository)->create(['message' => 'Add payment form']);
    BranchCommit::query()->create([
        'branch_id' => $branch->id,
        'commit_id' => $commit->id,
        'observed_at' => CarbonImmutable::parse('2026-11-20T09:15:00Z'),
    ]);

    GitEvent::factory()->for($repository)->create([
        'worktree_id' => $worktree->id,
        'branch_id' => $branch->id,
        'event_type' => GitEventType::CommitCreated,
        'occurred_at' => CarbonImmutable::parse('2026-11-20T09:15:05Z'),
    ]);

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20T09:00:00Z'));
    $session = app(StartSession::class)->execute($worktree, objective: 'Créer le formulaire de versement');
    app(AddBranchNote::class)->execute($branch, 'Attention aux arrondis TVA', NoteType::Reminder, 'Arrondi', session: $session);

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20T09:20:00Z'));
    $session = app(PauseSession::class)->execute($session);

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20T09:50:00Z'));
    $session = app(ResumeSession::class)->execute($session);

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20T10:10:00Z'));
    app(CompleteSession::class)->execute(
        $session,
        summary: 'Formulaire de versement terminé.',
        nextAction: 'Implémenter la validation du montant.',
    );

    $resumeContext = app(PrepareBranchResume::class)->execute($branch, $worktree);
    $payload = $resumeContext->toArray();

    expect($payload['schema_version'])->toBe(1)
        ->and($payload['project']['name'])->toBe('SmileStock')
        ->and($payload['repository']['name'])->toBe('smilestock-api')
        ->and($payload['worktree']['id'])->toBe($worktree->id)
        ->and($payload['branch']['name'])->toBe('feature/payment-integration')
        ->and($payload['branch_memory']['objective'])->toBe('Gérer les paiements partiels')
        ->and($payload['open_tasks'])->toHaveCount(1)
        ->and($payload['recent_notes'])->toHaveCount(1)
        ->and($payload['recent_commits'])->toHaveCount(1)
        ->and($payload['recent_git_events'])->toHaveCount(1)
        ->and($payload['last_session']['summary'])->toBe('Formulaire de versement terminé.')
        ->and($payload['last_session']['duration']['active_seconds'])->toBe(2400)
        ->and($payload['last_session']['duration']['paused_seconds'])->toBe(1800)
        ->and($payload['next_action'])->toBe('Implémenter la validation du montant.');

    $this->artisan('git-memory:branch:resume', [
        'branch' => $branch->id,
        '--json' => true,
    ])
        ->expectsOutputToContain('Implémenter la validation du montant.')
        ->assertExitCode(0);
});

it('handles a branch without sessions, memory, or next action gracefully', function (): void {
    $branch = Branch::factory()->create(['name' => 'feature/fresh-branch']);

    $resumeContext = app(PrepareBranchResume::class)->execute($branch);

    expect($resumeContext->branchMemory)->toBeNull()
        ->and($resumeContext->lastSession)->toBeNull()
        ->and($resumeContext->nextAction)->toBeNull()
        ->and($resumeContext->openTasks)->toBe([])
        ->and($resumeContext->recentNotes)->toBe([])
        ->and($resumeContext->recentCommits)->toBe([])
        ->and($resumeContext->recentGitEvents)->toBe([]);
});
