<?php

declare(strict_types=1);

namespace App\Livewire\Search;

use App\Application\Memory\Services\MemorySearchService;
use App\Domain\Branches\Models\Branch;
use App\Domain\Memory\Enums\SearchEntityType;
use App\Domain\Memory\Exceptions\MemoryException;
use App\Domain\Projects\Models\Project;
use App\Domain\Repositories\Models\Repository;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Recherche globale')]
final class SearchIndex extends Component
{
    #[Url]
    public string $query = '';

    #[Url]
    public string $entityType = '';

    #[Url]
    public string $repositoryId = '';

    public function render(MemorySearchService $searchService): View
    {
        $trimmed = trim($this->query);
        $hits = [];
        $searchError = null;
        $matchingProjects = collect();
        $matchingBranches = collect();

        if ($trimmed !== '') {
            try {
                $hits = $searchService->search(
                    query: $trimmed,
                    entityType: $this->entityType !== '' ? SearchEntityType::tryFrom($this->entityType) : null,
                    repositoryId: $this->repositoryId !== '' ? $this->repositoryId : null,
                    limit: 30,
                );
            } catch (MemoryException $exception) {
                $searchError = $exception->getMessage();
            }

            if ($this->entityType === '') {
                $likeTerm = '%'.$trimmed.'%';
                $matchingProjects = Project::query()
                    ->where('name', 'like', $likeTerm)
                    ->limit(5)
                    ->get();

                $matchingBranches = Branch::query()
                    ->with('repository')
                    ->whereNull('deleted_at')
                    ->where('name', 'like', $likeTerm)
                    ->limit(8)
                    ->get();
            }
        }

        return view('livewire.search.search-index', [
            'hits' => $hits,
            'searchError' => $searchError,
            'matchingProjects' => $matchingProjects,
            'matchingBranches' => $matchingBranches,
            'repositories' => Repository::query()->orderBy('name')->get(),
            'entityTypes' => SearchEntityType::cases(),
        ]);
    }
}
