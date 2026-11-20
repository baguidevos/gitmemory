<?php

declare(strict_types=1);

namespace App\Livewire\Tasks;

use App\Application\Memory\Actions\CreateBranchTask;
use App\Application\Memory\Actions\UpdateBranchTask;
use App\Domain\Branches\Models\Branch;
use App\Domain\Memory\Enums\MemorySource;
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
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Tâches')]
final class TaskIndex extends Component
{
    use InteractsWithHumanActor;
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $priority = '';

    #[Url]
    public string $viewMode = 'list';

    public string $createBranchId = '';

    public string $createTitle = '';

    public string $createDescription = '';

    public string $createPriority = 'medium';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedPriority(): void
    {
        $this->resetPage();
    }

    public function createTask(CreateBranchTask $createBranchTask): void
    {
        $this->requireAuthenticatedHumanActor();

        $this->validate([
            'createBranchId' => ['required', 'uuid'],
            'createTitle' => ['required', 'string', 'max:255'],
            'createDescription' => ['nullable', 'string', 'max:5000'],
            'createPriority' => ['nullable', 'string', Rule::enum(TaskPriority::class)],
        ]);

        $branch = Branch::query()->whereKey($this->createBranchId)->first();

        if ($branch === null) {
            $this->addError('createBranchId', 'Branche introuvable.');

            return;
        }

        $createBranchTask->execute(
            branch: $branch,
            title: trim($this->createTitle),
            description: trim($this->createDescription) !== '' ? trim($this->createDescription) : null,
            status: TaskStatus::Pending,
            priority: TaskPriority::tryFrom($this->createPriority),
            source: MemorySource::Manual,
        );

        $this->createTitle = '';
        $this->createDescription = '';
        $this->notifyToast('Tâche créée avec succès.');
    }

    public function updateStatus(string $taskId, string $nextStatus, UpdateBranchTask $updateBranchTask): void
    {
        $this->requireAuthenticatedHumanActor();

        $task = Task::query()->whereKey($taskId)->first();
        $parsedStatus = TaskStatus::tryFrom($nextStatus);

        if ($task === null || $parsedStatus === null) {
            $this->notifyToast('Tâche ou statut invalide.', 'error');

            return;
        }

        $updateBranchTask->execute($task, status: $parsedStatus);
        $this->notifyToast('Statut mis à jour.');
    }

    public function render(): View
    {
        $query = Task::query()
            ->with(['branch.repository.project'])
            ->orderByDesc('updated_at');

        if (trim($this->search) !== '') {
            $term = '%'.trim($this->search).'%';
            $query->where(static function ($subQuery) use ($term): void {
                $subQuery->where('title', 'like', $term)
                    ->orWhere('description', 'like', $term);
            });
        }

        if ($this->status !== '' && TaskStatus::tryFrom($this->status) !== null) {
            $query->where('status', $this->status);
        }

        if ($this->priority !== '' && TaskPriority::tryFrom($this->priority) !== null) {
            $query->where('priority', $this->priority);
        }

        return view('livewire.tasks.task-index', [
            'tasks' => $query->paginate(20),
            'branches' => Branch::query()->with('repository')->whereNull('deleted_at')->orderBy('name')->limit(100)->get(),
            'statuses' => TaskStatus::cases(),
            'priorities' => TaskPriority::cases(),
        ]);
    }
}
