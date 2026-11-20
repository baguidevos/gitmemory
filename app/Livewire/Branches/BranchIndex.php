<?php

declare(strict_types=1);

namespace App\Livewire\Branches;

use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
use App\Domain\Projects\Models\Project;
use App\Domain\Repositories\Models\Repository;
use App\Domain\Sessions\Enums\SessionStatus;
use App\Domain\Tasks\Enums\TaskStatus;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Branches')]
final class BranchIndex extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $projectId = '';

    #[Url]
    public string $repositoryId = '';

    #[Url]
    public string $status = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedProjectId(): void
    {
        $this->repositoryId = '';
        $this->resetPage();
    }

    public function updatedRepositoryId(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $query = Branch::query()
            ->with(['repository.project', 'latestMemoryVersion', 'worktrees'])
            ->withCount([
                'tasks as open_tasks_count' => static function ($taskQuery): void {
                    $taskQuery->whereIn('status', [TaskStatus::Pending->value, TaskStatus::InProgress->value]);
                },
                'sessions as active_sessions_count' => static function ($sessionQuery): void {
                    $sessionQuery->where('status', SessionStatus::Active->value);
                },
            ])
            ->whereNull('deleted_at')
            ->orderByDesc('last_seen_at');

        if (trim($this->search) !== '') {
            $query->where('name', 'like', '%'.trim($this->search).'%');
        }

        if ($this->projectId !== '') {
            $query->whereHas('repository', function ($repoQuery): void {
                $repoQuery->where('project_id', $this->projectId);
            });
        }

        if ($this->repositoryId !== '') {
            $query->where('repository_id', $this->repositoryId);
        }

        if ($this->status !== '' && BranchStatus::tryFrom($this->status) !== null) {
            $query->where('status', $this->status);
        }

        $repositoriesQuery = Repository::query()->orderBy('name');

        if ($this->projectId !== '') {
            $repositoriesQuery->where('project_id', $this->projectId);
        }

        return view('livewire.branches.branch-index', [
            'branches' => $query->paginate(15),
            'projects' => Project::query()->orderBy('name')->get(),
            'repositories' => $repositoriesQuery->get(),
            'statuses' => BranchStatus::cases(),
        ]);
    }
}
