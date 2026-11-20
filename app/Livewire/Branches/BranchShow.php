<?php

declare(strict_types=1);

namespace App\Livewire\Branches;

use App\Application\Memory\Actions\AddBranchNote;
use App\Application\Memory\Actions\CreateBranchMemory;
use App\Application\Memory\Actions\CreateBranchTask;
use App\Application\Memory\Actions\UpdateBranchMemory;
use App\Application\Memory\Actions\UpdateBranchTask;
use App\Application\Memory\Services\BranchMemoryService;
use App\Application\Memory\Services\MemoryVersionService;
use App\Application\Sessions\Actions\PrepareBranchResume;
use App\Application\Sessions\Actions\StartSession;
use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
use App\Domain\Events\Models\GitEvent;
use App\Domain\Memory\Enums\MemorySource;
use App\Domain\Memory\Exceptions\MemoryException;
use App\Domain\Notes\Enums\NoteType;
use App\Domain\Proposals\Enums\AiProposalStatus;
use App\Domain\Proposals\Models\AiProposal;
use App\Domain\Sessions\Exceptions\SessionException;
use App\Domain\Tasks\Enums\TaskPriority;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Tasks\Models\Task;
use App\Livewire\Concerns\InteractsWithHumanActor;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Branche')]
final class BranchShow extends Component
{
    use InteractsWithHumanActor;

    public Branch $branch;

    #[Url]
    public string $tab = 'overview';

    // Memory editor fields (aligned with BranchMemoryContent)
    public int $expectedVersion = 0;

    public string $memoryObjective = '';

    public string $memoryDescription = '';

    public string $memoryStatus = 'detected';

    public string $memoryCurrentState = '';

    public string $memoryCompletedWork = '';

    public string $memoryTechnicalDecisions = '';

    public string $memoryKnownIssues = '';

    public string $memoryRemainingWork = '';

    public string $memoryNextAction = '';

    public string $memoryChangeReason = '';

    // Quick task creation
    public string $newTaskTitle = '';

    public string $newTaskDescription = '';

    public string $newTaskPriority = 'medium';

    // Quick note creation
    public string $newNoteTitle = '';

    public string $newNoteContent = '';

    public string $newNoteType = 'observation';

    /** @var array<string, mixed>|null */
    public ?array $resumeContext = null;

    public function mount(Branch $branch, BranchMemoryService $branchMemoryService): void
    {
        $this->branch = $branch->load(['repository.project', 'worktrees']);
        $this->loadMemoryIntoForm($branchMemoryService);
    }

    public function saveMemory(
        BranchMemoryService $branchMemoryService,
        CreateBranchMemory $createBranchMemory,
        UpdateBranchMemory $updateBranchMemory,
    ): void {
        $this->requireAuthenticatedHumanActor();

        $this->validate([
            'memoryObjective' => ['nullable', 'string', 'max:2000'],
            'memoryDescription' => ['nullable', 'string', 'max:20000'],
            'memoryStatus' => ['required', 'string', Rule::enum(BranchStatus::class)],
            'memoryCurrentState' => ['nullable', 'string', 'max:10000'],
            'memoryNextAction' => ['nullable', 'string', 'max:2000'],
            'memoryChangeReason' => ['nullable', 'string', 'max:1000'],
        ]);

        $payload = [
            'objective' => $this->nullableText($this->memoryObjective),
            'description' => $this->nullableText($this->memoryDescription),
            'status' => $this->memoryStatus,
            'current_state' => $this->nullableText($this->memoryCurrentState),
            'completed_work' => $this->linesToList($this->memoryCompletedWork),
            'technical_decisions' => $this->linesToList($this->memoryTechnicalDecisions),
            'known_issues' => $this->linesToList($this->memoryKnownIssues),
            'remaining_work' => $this->linesToList($this->memoryRemainingWork),
            'next_action' => $this->nullableText($this->memoryNextAction),
        ];

        $reason = $this->nullableText($this->memoryChangeReason) ?? 'Mise à jour manuelle via l’interface';

        try {
            $current = $branchMemoryService->getCurrentMemory($this->branch);

            if ($current === null && $this->expectedVersion === 0) {
                $snapshot = $createBranchMemory->execute(
                    branch: $this->branch,
                    content: $payload,
                    source: MemorySource::Manual,
                    changeReason: $reason,
                );
            } else {
                $snapshot = $updateBranchMemory->execute(
                    branch: $this->branch,
                    content: $payload,
                    source: MemorySource::Manual,
                    changeReason: $reason,
                    expectedVersion: $this->expectedVersion,
                );
            }

            $this->expectedVersion = $snapshot->version;
            $this->memoryChangeReason = '';
            $this->notifyToast(sprintf('Mémoire enregistrée (version v%d).', $snapshot->version));
        } catch (MemoryException $exception) {
            $this->addError('memoryObjective', $exception->getMessage());
            $this->notifyToast($exception->getMessage(), 'error');
        }
    }

    public function addTask(CreateBranchTask $createBranchTask): void
    {
        $this->requireAuthenticatedHumanActor();

        $this->validate([
            'newTaskTitle' => ['required', 'string', 'max:255'],
            'newTaskDescription' => ['nullable', 'string', 'max:5000'],
            'newTaskPriority' => ['nullable', 'string', Rule::enum(TaskPriority::class)],
        ]);

        $createBranchTask->execute(
            branch: $this->branch,
            title: trim($this->newTaskTitle),
            description: $this->nullableText($this->newTaskDescription),
            status: TaskStatus::Pending,
            priority: TaskPriority::tryFrom($this->newTaskPriority),
            source: MemorySource::Manual,
        );

        $this->newTaskTitle = '';
        $this->newTaskDescription = '';
        $this->notifyToast('Tâche ajoutée à la branche.');
    }

    public function setTaskStatus(string $taskId, string $status, UpdateBranchTask $updateBranchTask): void
    {
        $this->requireAuthenticatedHumanActor();

        $task = Task::query()->where('branch_id', $this->branch->id)->whereKey($taskId)->first();
        $parsedStatus = TaskStatus::tryFrom($status);

        if ($task === null || $parsedStatus === null) {
            $this->notifyToast('Tâche ou statut invalide.', 'error');

            return;
        }

        $updateBranchTask->execute($task, status: $parsedStatus);
        $this->notifyToast('Statut de la tâche mis à jour.');
    }

    public function addNote(AddBranchNote $addBranchNote): void
    {
        $this->requireAuthenticatedHumanActor();

        $this->validate([
            'newNoteTitle' => ['nullable', 'string', 'max:255'],
            'newNoteContent' => ['required', 'string', 'max:20000'],
            'newNoteType' => ['required', 'string', Rule::enum(NoteType::class)],
        ]);

        $addBranchNote->execute(
            branch: $this->branch,
            content: trim($this->newNoteContent),
            type: NoteType::from($this->newNoteType),
            title: $this->nullableText($this->newNoteTitle),
            source: MemorySource::Manual,
        );

        $this->newNoteTitle = '';
        $this->newNoteContent = '';
        $this->notifyToast('Note enregistrée sur la branche.');
    }

    public function prepareResume(PrepareBranchResume $prepareBranchResume): void
    {
        $this->requireAuthenticatedHumanActor();

        $this->resumeContext = $prepareBranchResume->execute($this->branch)->toArray();
        $this->notifyToast('Contexte de reprise généré.');
    }

    public function startSession(StartSession $startSession): void
    {
        $this->requireAuthenticatedHumanActor();

        $worktree = $this->branch->worktrees()->first();

        if ($worktree === null) {
            $this->notifyToast('Aucun worktree attaché à cette branche pour démarrer une session.', 'error');

            return;
        }

        try {
            $session = $startSession->execute($worktree);
            $this->notifyToast('Session démarrée.');
            $this->redirectRoute('sessions.show', ['session' => $session->id]);
        } catch (SessionException $exception) {
            $this->notifyToast($exception->getMessage(), 'error');
        }
    }

    public function render(
        BranchMemoryService $branchMemoryService,
        MemoryVersionService $memoryVersionService,
    ): View {
        $currentMemory = $branchMemoryService->getCurrentMemory($this->branch);
        $memoryVersions = $memoryVersionService->listVersions($this->branch);

        $pendingProposals = AiProposal::query()
            ->with('agentConnection')
            ->where('target_id', $this->branch->id)
            ->where('status', AiProposalStatus::Pending->value)
            ->orderByDesc('created_at')
            ->get();

        return view('livewire.branches.branch-show', [
            'currentMemory' => $currentMemory,
            'memoryVersions' => $memoryVersions,
            'tasks' => $this->branch->tasks()->orderBy('position')->orderByDesc('created_at')->get(),
            'notes' => $this->branch->notes()->with('session')->orderByDesc('created_at')->get(),
            'commits' => $this->branch->commits()->orderByDesc('committed_at')->limit(30)->get(),
            'gitEvents' => GitEvent::query()->where('branch_id', $this->branch->id)->orderByDesc('occurred_at')->limit(30)->get(),
            'sessions' => $this->branch->sessions()->with('worktree')->orderByDesc('started_at')->limit(20)->get(),
            'pendingProposals' => $pendingProposals,
            'branchStatuses' => BranchStatus::cases(),
            'taskStatuses' => TaskStatus::cases(),
            'taskPriorities' => TaskPriority::cases(),
            'noteTypes' => NoteType::cases(),
        ]);
    }

    private function loadMemoryIntoForm(BranchMemoryService $branchMemoryService): void
    {
        $current = $branchMemoryService->getCurrentMemory($this->branch);

        if ($current === null) {
            $this->expectedVersion = 0;
            $this->memoryStatus = $this->branch->status->value;

            return;
        }

        $this->expectedVersion = $current->version;
        $this->memoryObjective = $current->content->objective ?? '';
        $this->memoryDescription = $current->content->description ?? '';
        $this->memoryStatus = $current->content->status->value;
        $this->memoryCurrentState = $current->content->currentState ?? '';
        $this->memoryCompletedWork = implode("\n", $current->content->completedWork);
        $this->memoryTechnicalDecisions = implode("\n", $current->content->technicalDecisions);
        $this->memoryKnownIssues = implode("\n", $current->content->knownIssues);
        $this->memoryRemainingWork = implode("\n", $current->content->remainingWork);
        $this->memoryNextAction = $current->content->nextAction ?? '';
    }

    private function nullableText(string $value): ?string
    {
        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    /**
     * @return list<string>
     */
    private function linesToList(string $raw): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
        $result = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);

            if ($trimmed !== '') {
                $result[] = $trimmed;
            }
        }

        return $result;
    }
}
