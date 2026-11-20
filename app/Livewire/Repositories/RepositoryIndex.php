<?php

declare(strict_types=1);

namespace App\Livewire\Repositories;

use App\Application\Synchronization\Services\RepositorySyncService;
use App\Domain\Repositories\Models\Repository;
use App\Livewire\Concerns\InteractsWithHumanActor;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

#[Layout('layouts.app')]
#[Title('Repositories')]
final class RepositoryIndex extends Component
{
    use InteractsWithHumanActor;
    use WithPagination;

    #[Url]
    public string $search = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function syncRepository(string $repositoryId, RepositorySyncService $syncService): void
    {
        $this->requireAuthenticatedHumanActor();

        $repository = Repository::query()->whereKey($repositoryId)->first();

        if ($repository === null) {
            $this->notifyToast('Repository introuvable.', 'error');

            return;
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit(120);
        }

        try {
            $report = $syncService->syncFull($repository);
            $this->notifyToast(sprintf(
                'Repository « %s » synchronisé (%d branche(s) synchronisée(s)).',
                $repository->name,
                count($report->commitReports),
            ));
        } catch (Throwable $exception) {
            $this->notifyToast($exception->getMessage(), 'error');
        }
    }

    public function render(): View
    {
        $query = Repository::query()
            ->with('project')
            ->withCount(['branches', 'worktrees', 'gitEvents'])
            ->orderBy('name');

        if (trim($this->search) !== '') {
            $term = '%'.trim($this->search).'%';
            $query->where(static function ($subQuery) use ($term): void {
                $subQuery->where('name', 'like', $term)
                    ->orWhere('path', 'like', $term);
            });
        }

        return view('livewire.repositories.repository-index', [
            'repositories' => $query->paginate(15),
        ]);
    }
}
