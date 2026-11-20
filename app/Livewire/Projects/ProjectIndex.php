<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Application\Projects\Services\ProjectDiscoveryService;
use App\Domain\Projects\Models\Project;
use App\Infrastructure\Filesystem\LocalDirectoryBrowser;
use App\Livewire\Concerns\InteractsWithHumanActor;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Native\Desktop\Dialog;
use Throwable;

#[Layout('layouts.app')]
#[Title('Projets')]
final class ProjectIndex extends Component
{
    use InteractsWithHumanActor;
    use WithPagination;

    #[Url]
    public string $search = '';

    public string $discoverPath = '';

    public string $discoverName = '';

    public bool $browserModalOpen = false;

    public string $browsingPath = '';

    public string $browserJumpPath = '';

    public string $browserSearch = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function chooseFolder(LocalDirectoryBrowser $directoryBrowser): void
    {
        $this->requireAuthenticatedHumanActor();

        if ((bool) config('nativephp-internal.running', false)) {
            try {
                $selected = Dialog::new()
                    ->title('Choisir un dossier de projet Git')
                    ->folders()
                    ->button('Sélectionner')
                    ->open();

                if (is_string($selected) && trim($selected) !== '') {
                    $this->discoverPath = $selected;
                    $this->resetErrorBag('discoverPath');

                    return;
                }
            } catch (Throwable) {
                // Fallback gracefully to the built-in local directory browser modal.
            }
        }

        $initialPath = trim($this->discoverPath) !== '' && is_dir($this->discoverPath)
            ? $this->discoverPath
            : $directoryBrowser->defaultRoot();

        $this->browsingPath = $initialPath;
        $this->browserJumpPath = $initialPath;
        $this->browserSearch = '';
        $this->browserModalOpen = true;
    }

    public function navigateDirectory(string $path): void
    {
        $this->requireAuthenticatedHumanActor();

        if (is_dir($path)) {
            $real = realpath($path);
            $resolved = $real !== false ? $real : $path;
            $this->browsingPath = $resolved;
            $this->browserJumpPath = $resolved;
            $this->browserSearch = '';
            $this->resetErrorBag('browserJumpPath');
        }
    }

    public function jumpToDirectory(): void
    {
        $this->requireAuthenticatedHumanActor();

        $target = trim($this->browserJumpPath);

        if ($target === '' || ! is_dir($target)) {
            $this->addError('browserJumpPath', 'Ce dossier est introuvable ou inaccessible.');

            return;
        }

        $this->navigateDirectory($target);
    }

    public function goHomeDirectory(LocalDirectoryBrowser $directoryBrowser): void
    {
        $this->navigateDirectory($directoryBrowser->defaultRoot());
    }

    public function selectBrowsedDirectory(?string $path = null): void
    {
        $this->requireAuthenticatedHumanActor();

        $chosen = $path !== null && trim($path) !== '' ? $path : $this->browsingPath;

        if ($chosen !== '' && is_dir($chosen)) {
            $this->discoverPath = $chosen;
            $this->resetErrorBag('discoverPath');
        }

        $this->browserModalOpen = false;
    }

    public function closeBrowserModal(): void
    {
        $this->browserModalOpen = false;
    }

    public function discoverProject(ProjectDiscoveryService $discoveryService): void
    {
        $this->requireAuthenticatedHumanActor();

        $validated = $this->validate([
            'discoverPath' => ['required', 'string', 'max:1000'],
            'discoverName' => ['nullable', 'string', 'max:150'],
        ]);

        if (function_exists('set_time_limit')) {
            @set_time_limit(180);
        }

        try {
            $report = $discoveryService->discover(
                rootPath: (string) $validated['discoverPath'],
                projectName: isset($validated['discoverName']) && trim((string) $validated['discoverName']) !== ''
                    ? trim((string) $validated['discoverName'])
                    : null,
            );

            $this->discoverPath = '';
            $this->discoverName = '';
            $this->notifyToast(sprintf(
                'Projet « %s » découvert (%d dépôt(s) créé(s), %d mis à jour).',
                $report->project->name,
                $report->repositoriesCreated,
                $report->repositoriesUpdated,
            ));
        } catch (Throwable $exception) {
            $this->addError('discoverPath', $exception->getMessage());
            $this->notifyToast($exception->getMessage(), 'error');
        }
    }

    public function render(LocalDirectoryBrowser $directoryBrowser): View
    {
        $query = Project::query()
            ->withCount(['repositories', 'branches'])
            ->with(['repositories' => static function ($repoQuery): void {
                $repoQuery->withCount('worktrees')->orderBy('name');
            }])
            ->orderBy('name');

        if (trim($this->search) !== '') {
            $term = '%'.trim($this->search).'%';
            $query->where(static function ($subQuery) use ($term): void {
                $subQuery->where('name', 'like', $term)
                    ->orWhere('description', 'like', $term);
            });
        }

        $directoryListing = $this->browserModalOpen
            ? $directoryBrowser->listDirectory(
                path: $this->browsingPath !== '' ? $this->browsingPath : $directoryBrowser->defaultRoot(),
                filter: $this->browserSearch,
            )
            : null;

        return view('livewire.projects.project-index', [
            'projects' => $query->paginate(12),
            'directoryListing' => $directoryListing,
        ]);
    }
}
