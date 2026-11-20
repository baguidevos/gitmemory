<?php

declare(strict_types=1);

use App\Application\Memory\Actions\CreateBranchMemory;
use App\Application\Memory\Actions\UpdateBranchMemory;
use App\Application\Memory\Services\BranchMemoryService;
use App\Domain\Branches\Models\Branch;
use App\Domain\Memory\Enums\MemorySource;
use App\Domain\Notes\Models\Note;
use App\Domain\Projects\Models\Project;
use App\Domain\Repositories\Models\Repository;
use App\Domain\Sessions\Enums\SessionStatus;
use App\Domain\Sessions\Models\Session;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Tasks\Models\Task;
use App\Domain\Worktrees\Models\Worktree;
use App\Livewire\Branches\BranchShow;
use App\Livewire\Notes\NoteIndex;
use App\Livewire\Projects\ProjectIndex;
use App\Livewire\Search\SearchIndex;
use App\Livewire\Sessions\SessionShow;
use App\Livewire\Tasks\TaskIndex;
use App\Models\User;
use Livewire\Livewire;

it('manages branch memory with optimistic version control, tasks, notes, sessions, and FTS5 search via Livewire', function (): void {
    $user = User::factory()->create();
    $project = Project::factory()->create();
    $repository = Repository::factory()->for($project)->create();
    $branch = Branch::factory()->for($repository)->create(['name' => 'feature/livewire-ui']);
    $worktree = Worktree::factory()->for($repository)->for($branch)->primary()->create();

    $this->actingAs($user);

    // 1. Create branch memory v1 via BranchShow
    Livewire::test(BranchShow::class, ['branch' => $branch])
        ->set('memoryObjective', 'Construire interface Livewire 4')
        ->set('memoryNextAction', 'Valider les propositions IA')
        ->call('saveMemory')
        ->assertSet('expectedVersion', 1);

    expect(app(BranchMemoryService::class)->getCurrentMemory($branch)?->version)->toBe(1);

    // Concurrent edit bumps version to 2 -> stale form gets version conflict error
    app(UpdateBranchMemory::class)->execute(
        branch: $branch,
        content: ['objective' => 'Version 2 concurrente'],
        source: MemorySource::Manual,
        changeReason: 'Concurrent',
        expectedVersion: 1,
    );

    Livewire::test(BranchShow::class, ['branch' => $branch])
        ->set('expectedVersion', 1)
        ->set('memoryObjective', 'Écrasement interdit')
        ->call('saveMemory')
        ->assertHasErrors('memoryObjective');

    // 2. Tasks creation & status update via TaskIndex
    Livewire::test(TaskIndex::class)
        ->set('createBranchId', $branch->id)
        ->set('createTitle', 'Tâche depuis Livewire')
        ->set('createPriority', 'high')
        ->call('createTask');

    $task = Task::query()->where('branch_id', $branch->id)->firstOrFail();

    Livewire::test(TaskIndex::class)
        ->call('updateStatus', $task->id, TaskStatus::Completed->value);

    expect($task->refresh()->status)->toBe(TaskStatus::Completed);

    // 3. Notes creation & edit preserves original source
    $agentNote = Note::factory()->for($branch)->create([
        'title' => 'Note Agent',
        'content' => 'Contenu initial agent',
        'source' => MemorySource::Agent,
    ]);

    Livewire::test(NoteIndex::class)
        ->call('startEdit', $agentNote->id)
        ->set('editContent', 'Contenu corrigé par humain')
        ->call('saveEdit');

    $agentNote->refresh();
    expect($agentNote->content)->toBe('Contenu corrigé par humain')
        ->and($agentNote->source)->toBe(MemorySource::Agent);

    // 4. Session lifecycle via SessionShow
    $session = Session::factory()->for($worktree)->for($branch)->create(['status' => SessionStatus::Active]);

    Livewire::test(SessionShow::class, ['session' => $session])
        ->call('pause')
        ->assertSee('paused')
        ->call('resume')
        ->assertSee('active')
        ->set('summaryText', 'Session terminée depuis UI')
        ->call('saveSummary')
        ->call('complete');

    $session->refresh();
    expect($session->status)->toBe(SessionStatus::Completed)
        ->and($session->summary)->toBe('Session terminée depuis UI');

    // 5. Global FTS5 Search via SearchIndex
    app(CreateBranchMemory::class); // ensure service wired
    Livewire::test(SearchIndex::class)
        ->set('query', 'Tâche depuis Livewire')
        ->assertSee('Tâche depuis Livewire');
});

it('allows browsing and selecting a local folder in ProjectIndex without manual copy-paste', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $workspacePath = base_path();

    Livewire::test(ProjectIndex::class)
        ->call('chooseFolder')
        ->assertSet('browserModalOpen', true)
        ->call('navigateDirectory', $workspacePath)
        ->assertSet('browsingPath', $workspacePath)
        ->call('selectBrowsedDirectory', $workspacePath)
        ->assertSet('browserModalOpen', false)
        ->assertSet('discoverPath', $workspacePath);
});
