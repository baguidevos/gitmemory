<div>
    <x-ui.page-header
        title="Repositories"
        subtitle="État de disponibilité, dernière synchronisation et actions sur vos dépôts Git locaux."
    />

    <div class="mb-4">
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="Rechercher un repository..."
               class="w-full max-w-sm rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-sky-500 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
    </div>

    @if ($repositories->isEmpty())
        <x-ui.empty-state title="Aucun repository suivi" description="Lancez une découverte depuis la page Projets." />
    @else
        <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="min-w-full divide-y divide-slate-200 text-left text-xs dark:divide-slate-800">
                <thead class="bg-slate-50 text-slate-500 dark:bg-slate-950/60 dark:text-slate-400">
                    <tr>
                        <th class="px-4 py-3 font-semibold">Repository</th>
                        <th class="px-4 py-3 font-semibold">Projet</th>
                        <th class="px-4 py-3 font-semibold">État</th>
                        <th class="px-4 py-3 font-semibold">Branches / Worktrees</th>
                        <th class="px-4 py-3 font-semibold">Dernière sync</th>
                        <th class="px-4 py-3 text-right font-semibold">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($repositories as $repository)
                        <tr wire:key="repo-{{ $repository->id }}">
                            <td class="px-4 py-3">
                                <p class="font-semibold text-slate-900 dark:text-white">{{ $repository->name }}</p>
                                <p class="font-mono text-[11px] text-slate-500 dark:text-slate-400">
                                    {{ \App\Support\DisplayPathFormatter::shorten($repository->path) }}
                                </p>
                            </td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">
                                {{ $repository->project?->name ?? '—' }}
                            </td>
                            <td class="px-4 py-3">
                                <x-ui.status-badge :status="$repository->is_available ? 'active' : 'error'" :label="$repository->is_available ? 'disponible' : 'indisponible'" />
                            </td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">
                                {{ $repository->branches_count }} / {{ $repository->worktrees_count }}
                            </td>
                            <td class="px-4 py-3 text-slate-500 dark:text-slate-400">
                                {{ $repository->last_scanned_at?->diffForHumans() ?? 'jamais' }}
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="inline-flex items-center gap-2">
                                    <a href="{{ route('branches.index', ['repositoryId' => $repository->id]) }}"
                                       class="rounded-md border border-slate-200 px-2.5 py-1 font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">
                                        Branches
                                    </a>
                                    <button type="button" wire:click="syncRepository('{{ $repository->id }}')" wire:loading.attr="disabled"
                                            class="rounded-md bg-slate-900 px-2.5 py-1 font-medium text-white hover:bg-slate-800 disabled:opacity-50 dark:bg-sky-500 dark:text-slate-950">
                                        Sync
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">
            {{ $repositories->links() }}
        </div>
    @endif
</div>
