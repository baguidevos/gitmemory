<div>
    <x-ui.page-header title="Recherche globale (SQLite FTS5)" subtitle="Recherche plein texte dans les mémoires techniques, notes, tâches, projets et branches." />

    <div class="mb-5 grid gap-3 sm:grid-cols-12">
        <input type="search" wire:model.live.debounce.300ms="query" placeholder="Rechercher un terme technique, une décision, une tâche..." autofocus
               class="rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm sm:col-span-6 dark:border-slate-700 dark:bg-slate-900">
        <select wire:model.live="entityType" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs sm:col-span-3 dark:border-slate-700 dark:bg-slate-900">
            <option value="">Tous les types FTS5</option>
            @foreach ($entityTypes as $et)
                <option value="{{ $et->value }}">{{ $et->value }}</option>
            @endforeach
        </select>
        <select wire:model.live="repositoryId" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs sm:col-span-3 dark:border-slate-700 dark:bg-slate-900">
            <option value="">Tous les repositories</option>
            @foreach ($repositories as $repo)
                <option value="{{ $repo->id }}">{{ $repo->name }}</option>
            @endforeach
        </select>
    </div>

    @if ($searchError)
        <div class="mb-4 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-700 dark:border-rose-900/60 dark:bg-rose-950/50 dark:text-rose-300">
            {{ $searchError }}
        </div>
    @endif

    @if (trim($query) === '')
        <x-ui.empty-state title="Saisissez un terme de recherche" description="Le moteur SQLite FTS5 interroge directement l'index de mémoire, notes et tâches." />
    @else
        @if ($matchingProjects->isNotEmpty() || $matchingBranches->isNotEmpty())
            <div class="mb-5 grid gap-4 sm:grid-cols-2">
                @if ($matchingProjects->isNotEmpty())
                    <section class="rounded-xl border border-slate-200 bg-white p-4 text-xs dark:border-slate-800 dark:bg-slate-900">
                        <h2 class="mb-2 font-semibold text-slate-500 uppercase">Projets</h2>
                        @foreach ($matchingProjects as $project)
                            <a wire:key="sp-{{ $project->id }}" href="{{ route('projects.show', $project) }}" class="block py-1 font-medium text-sky-600 hover:underline dark:text-sky-400">
                                {{ $project->name }}
                            </a>
                        @endforeach
                    </section>
                @endif
                @if ($matchingBranches->isNotEmpty())
                    <section class="rounded-xl border border-slate-200 bg-white p-4 text-xs dark:border-slate-800 dark:bg-slate-900">
                        <h2 class="mb-2 font-semibold text-slate-500 uppercase">Branches</h2>
                        @foreach ($matchingBranches as $branch)
                            <a wire:key="sb-{{ $branch->id }}" href="{{ route('branches.show', $branch) }}" class="block py-1 font-mono text-sky-600 hover:underline dark:text-sky-400">
                                {{ $branch->repository?->name }} / {{ $branch->name }}
                            </a>
                        @endforeach
                    </section>
                @endif
            </div>
        @endif

        <section class="space-y-3">
            <h2 class="text-xs font-semibold uppercase tracking-wider text-slate-500">Résultats FTS5 ({{ count($hits) }})</h2>
            @forelse ($hits as $hit)
                <a wire:key="hit-{{ $hit->entityType->value }}-{{ $hit->entityId }}"
                   href="{{ route('branches.show', ['branch' => $hit->branchId]) }}"
                   class="block rounded-xl border border-slate-200 bg-white p-4 text-xs transition hover:border-sky-400 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-sky-500/60">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-semibold text-slate-900 dark:text-white">{{ $hit->title }}</span>
                        <x-ui.status-badge :status="$hit->entityType->value" />
                    </div>
                    @if ($hit->snippet)
                        <p class="mt-1.5 text-slate-600 dark:text-slate-300">{{ strip_tags($hit->snippet) }}</p>
                    @endif
                </a>
            @empty
                <x-ui.empty-state title="Aucun résultat FTS5" description="Essayez un autre mot-clé ou élargissez les filtres." />
            @endforelse
        </section>
    @endif
</div>
