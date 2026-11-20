<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Application\Synchronization\Services\RepositorySyncService;
use App\Domain\Branches\Models\Branch;
use App\Domain\Events\Models\GitEvent;
use App\Domain\Projects\Models\Project;
use App\Domain\Repositories\Models\Repository;
use App\Livewire\Concerns\InteractsWithHumanActor;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

#[Layout('layouts.app')]
#[Title('Détail du projet')]
final class ProjectShow extends Component
{
    use InteractsWithHumanActor;

    public Project $project;

    public function mount(Project $project): void
    {
        $this->project = $project;
    }

    public function syncRepository(string $repositoryId, RepositorySyncService $syncService): void
    {
        $this->requireAuthenticatedHumanActor();

        $repository = Repository::query()
            ->where('project_id', $this->project->id)
            ->whereKey($repositoryId)
            ->first();

        if ($repository === null) {
            $this->notifyToast('Repository introuvable dans ce projet.', 'error');

            return;
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit(120);
        }

        try {
            $report = $syncService->syncFull($repository);
            $this->notifyToast(sprintf(
                'Synchronisation terminée pour %s (%d branche(s) traitée(s)).',
                $repository->name,
                count($report->commitReports),
            ));
        } catch (Throwable $exception) {
            $this->notifyToast($exception->getMessage(), 'error');
        }
    }

    public function render(): View
    {
        $repositories = $this->project->repositories()
            ->with(['worktrees.branch'])
            ->withCount(['branches', 'worktrees'])
            ->orderBy('name')
            ->get();

        $repositoryIds = $repositories->pluck('id')->all();

        $recentBranches = Branch::query()
            ->with(['repository', 'latestMemoryVersion'])
            ->whereIn('repository_id', $repositoryIds)
            ->whereNull('deleted_at')
            ->orderByDesc('last_seen_at')
            ->limit(10)
            ->get();

        $recentEvents = GitEvent::query()
            ->with(['repository', 'branch'])
            ->whereIn('repository_id', $repositoryIds)
            ->orderByDesc('occurred_at')
            ->limit(10)
            ->get();

        return view('livewire.projects.project-show', [
            'repositories' => $repositories,
            'recentBranches' => $recentBranches,
            'recentEvents' => $recentEvents,
        ]);
    }
}
