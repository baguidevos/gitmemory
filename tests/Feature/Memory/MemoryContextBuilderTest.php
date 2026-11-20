<?php

declare(strict_types=1);

use App\Application\Memory\Actions\AddBranchNote;
use App\Application\Memory\Actions\CompleteBranchTask;
use App\Application\Memory\Actions\CreateBranchMemory;
use App\Application\Memory\Actions\CreateBranchTask;
use App\Application\Memory\Services\MemoryContextBuilder;
use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
use App\Domain\Commits\Models\BranchCommit;
use App\Domain\Commits\Models\Commit;
use App\Domain\Notes\Enums\NoteType;
use App\Domain\Projects\Models\Project;
use App\Domain\Repositories\Models\Repository;

it('builds a structured, bounded, JSON-serializable branch context', function (): void {
    $project = Project::factory()->create(['name' => 'SmileStock']);
    $repository = Repository::factory()->for($project)->create(['name' => 'smilestock-api']);
    $branch = Branch::factory()->for($repository)->create(['name' => 'feature/partial-payments']);

    app(CreateBranchMemory::class)->execute($branch, [
        'objective' => 'Gérer les paiements partiels',
        'description' => 'Support des versements échelonnés.',
        'status' => BranchStatus::InProgress->value,
        'technical_decisions' => ['Stocker les montants en centimes'],
        'next_action' => 'Terminer la validation des montants',
    ]);

    app(CreateBranchTask::class)->execute($branch, 'Tâche en attente 1');
    app(CreateBranchTask::class)->execute($branch, 'Tâche en attente 2');
    $completedTask = app(CreateBranchTask::class)->execute($branch, 'Tâche déjà terminée');
    app(CompleteBranchTask::class)->execute($completedTask);

    app(AddBranchNote::class)->execute($branch, 'Note 1', NoteType::Observation, 'Obs 1');
    app(AddBranchNote::class)->execute($branch, 'Choisir SQLite WAL', NoteType::TechnicalDecision, 'Base locale');
    app(AddBranchNote::class)->execute($branch, 'Note 3', NoteType::Reminder, 'Rappel');

    for ($i = 1; $i <= 4; $i++) {
        $commit = Commit::factory()->for($repository)->create([
            'message' => 'Commit #'.$i,
            'committed_at' => now()->subMinutes(10 - $i),
        ]);

        BranchCommit::query()->create([
            'branch_id' => $branch->id,
            'commit_id' => $commit->id,
            'observed_at' => now(),
        ]);
    }

    $contextBuilder = app(MemoryContextBuilder::class);

    $fullContext = $contextBuilder->build(
        branch: $branch,
        includeTasks: true,
        includeNotes: true,
        includeRecentCommits: true,
        recentNotesLimit: 2,
        recentCommitsLimit: 2,
    );

    expect($fullContext->project['name'])->toBe('SmileStock')
        ->and($fullContext->repository['name'])->toBe('smilestock-api')
        ->and($fullContext->branch['name'])->toBe('feature/partial-payments')
        ->and($fullContext->memory['objective'])->toBe('Gérer les paiements partiels')
        ->and($fullContext->tasks)->toHaveCount(2)
        ->and($fullContext->notes)->toHaveCount(2)
        ->and($fullContext->recentCommits)->toHaveCount(2)
        ->and($fullContext->technicalDecisions)->toContain('Stocker les montants en centimes')
        ->and($fullContext->technicalDecisions)->toContain('Base locale: Choisir SQLite WAL')
        ->and(json_encode($fullContext))->toBeString();

    $minimalContext = $contextBuilder->build(
        branch: $branch,
        includeTasks: false,
        includeNotes: false,
        includeRecentCommits: false,
    );

    expect($minimalContext->tasks)->toBeNull()
        ->and($minimalContext->notes)->toBeNull()
        ->and($minimalContext->recentCommits)->toBeNull()
        ->and($minimalContext->memory['version'])->toBe(1);
});
