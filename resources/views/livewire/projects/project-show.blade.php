<div>
    <x-ui.page-header
        :title="$project->name"
        :subtitle="$project->description ?? 'Repositories, worktrees, branches et événements récents du projet.'"
    >
        <x-slot:actions>
            <a href="{{ route('projects.index') }}"
               class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
                ← Retour aux projets
            </a>
        </x-slot:actions>
    </x-ui.page-header>

    <!-- Repositories -->
    <section class="mb-6 rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <h2 class="mb-3 text-sm font-semibold text-slate-900 dark:text-white">Repositories ({{ $repositories->count() }})</h2>
        @if ($repositories->isEmpty())
            <x-ui.empty-state title="Aucun repository associé" />
        @else
            <div class="divide-y divide-slate-100 dark:divide-slate-800">
                @foreach ($repositories as $repository)
                    <div wire:key="proj-repo-{{ $repository->id }}" class="flex flex-col gap-3 py-3 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <span class="text-sm font-semibold text-slate-900 dark:text-white">{{ $repository->name }}</span>
                                <x-ui.status-badge :status="$repository->is_available ? 'active' : 'error'" :label="$repository->is_available ? 'disponible' : 'indisponible'" />
                            </div>
                            <p class="mt-0.5 truncate font-mono text-xs text-slate-500 dark:text-slate-400">
                                {{ \App\Support\DisplayPathFormatter::shorten($repository->path) }}
                            </p>
                            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                                {{ $repository->branches_count }} branche(s) · {{ $repository->worktrees_count }} worktree(s) ·
                                Dernière sync : {{ $repository->last_scanned_at?->diffForHumans() ?? 'jamais' }}
                            </p>
                        </div>
                        <div class="flex shrink-0 items-center gap-2">
                            <a href="{{ route('branches.index', ['repositoryId' => $repository->id]) }}"
                               class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">
                                Branches
                            </a>
                            <button type="button" wire:click="syncRepository('{{ $repository->id }}')" wire:loading.attr="disabled"
                                    class="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-slate-800 disabled:opacity-50 dark:bg-sky-500 dark:text-slate-950">
                                Synchroniser
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    <div class="grid gap-6 lg:grid-cols-2">
        <!-- Branches récentes -->
        <section class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-3 text-sm font-semibold text-slate-900 dark:text-white">Branches récentes</h2>
            <div class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse ($recentBranches as $branch)
                    <a wire:key="proj-branch-{{ $branch->id }}" href="{{ route('branches.show', $branch) }}"
                       class="flex items-center justify-between gap-2 py-2.5 text-xs hover:text-sky-600 dark:hover:text-sky-400">
                        <span class="truncate font-mono font-medium">{{ $branch->name }}</span>
                        <x-ui.status-badge :status="$branch->status->value" />
                    </a>
                @empty
                    <p class="text-xs text-slate-500">Aucune branche active.</p>
                @endforelse
            </div>
        </section>

        <!-- Événements récents -->
        <section class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-3 text-sm font-semibold text-slate-900 dark:text-white">Événements Git récents</h2>
            <div class="divide-y divide-slate-100 text-xs dark:divide-slate-800">
                @forelse ($recentEvents as $event)
                    <div wire:key="proj-ev-{{ $event->id }}" class="flex items-center justify-between gap-2 py-2.5">
                        <span class="font-medium text-slate-800 dark:text-slate-200">{{ $event->event_type->value }}</span>
                        <span class="text-slate-400">{{ $event->occurred_at->diffForHumans() }}</span>
                    </div>
                @empty
                    <p class="text-xs text-slate-500">Aucun événement Git enregistré.</p>
                @endforelse
            </div>
        </section>
    </div>
</div>
