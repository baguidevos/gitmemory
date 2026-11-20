<?php

declare(strict_types=1);

namespace App\Livewire\History;

use App\Domain\Events\Enums\GitEventType;
use App\Domain\Events\Models\GitEvent;
use App\Domain\Repositories\Models\Repository;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Historique Git')]
final class HistoryIndex extends Component
{
    use WithPagination;

    #[Url]
    public string $repositoryId = '';

    #[Url]
    public string $eventType = '';

    public function updatedRepositoryId(): void
    {
        $this->resetPage();
    }

    public function updatedEventType(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $query = GitEvent::query()
            ->with(['repository.project', 'branch', 'worktree'])
            ->orderByDesc('occurred_at');

        if ($this->repositoryId !== '') {
            $query->where('repository_id', $this->repositoryId);
        }

        if ($this->eventType !== '' && GitEventType::tryFrom($this->eventType) !== null) {
            $query->where('event_type', $this->eventType);
        }

        return view('livewire.history.history-index', [
            'events' => $query->paginate(25),
            'repositories' => Repository::query()->orderBy('name')->get(),
            'eventTypes' => GitEventType::cases(),
        ]);
    }
}
