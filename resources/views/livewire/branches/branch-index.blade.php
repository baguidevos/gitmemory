<div>
    <x-ui.page-header
        title="Branches"
        subtitle="Explorez les branches Git, leur mémoire technique, tâches ouvertes et sessions."
    />

    <!-- Filtres -->
    <div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="Nom de branche..."
               class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-sky-500 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">

        <select wire:model.live="projectId"
                class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-sky-500 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
            <option value="">Tous les projets</option>
            @foreach ($projects as $project)
                <option value="{{ $project->id }}">{{ $project->name }}</option>
            @endforeach
        </select>

        <select wire:model.live="repositoryId"
                class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-sky-500 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
            <option value="">Tous les repositories</option>
            @foreach ($repositories as $repository)
                <option value="{{ $repository->id }}">{{ $repository->name }}</option>
            @endforeach
        </select>

        <select wire:model.live="status"
                class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-sky-500 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
            <option value="">Tous les statuts</option>
            @foreach ($statuses as $branchStatus)
                <option value="{{ $branchStatus->value }}">{{ $branchStatus->value }}</option>
            @endforeach
        </select>
    </div>

    @if ($branches->isEmpty())
        <x-ui.empty-state title="Aucune branche trouvée" description="Ajustez vos filtres ou synchronisez vos dépôts." />
    @else
        <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="min-w-full divide-y divide-slate-200 text-left text-xs dark:divide-slate-800">
                <thead class="bg-slate-50 text-slate-500 dark:bg-slate-950/60 dark:text-slate-400">
                    <tr>
                        <th class="px-4 py-3 font-semibold">Branche</th>
                        <th class="px-4 py-3 font-semibold">Repository</th>
                        <th class="px-4 py-3 font-semibold">Statut</th>
                        <th class="px-4 py-3 font-semibold">Mémoire</th>
                        <th class="px-4 py-3 font-semibold">Tâches / Sessions</th>
                        <th class="px-4 py-3 text-right font-semibold">Dernière vue</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($branches as $branch)
                        <tr wire:key="branch-{{ $branch->id }}" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="px-4 py-3">
                                <a href="{{ route('branches.show', $branch) }}" class="font-mono font-semibold text-sky-600 hover:underline dark:text-sky-400">
                                    {{ $branch->name }}
                                </a>
                            </td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">
                                {{ $branch->repository?->project?->name }} / {{ $branch->repository?->name }}
                            </td>
                            <td class="px-4 py-3">
                                <x-ui.status-badge :status="$branch->status->value" />
                            </td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">
                                {{ $branch->latestMemoryVersion !== null ? 'v'.$branch->latestMemoryVersion->version : '—' }}
                            </td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">
                                {{ $branch->open_tasks_count }} ouverte(s)
                                @if ($branch->active_sessions_count > 0)
                                    <span class="ml-1.5 text-emerald-600 dark:text-emerald-400">· session active</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right text-slate-500 dark:text-slate-400">
                                {{ $branch->last_seen_at?->diffForHumans() ?? '—' }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">
            {{ $branches->links() }}
        </div>
    @endif
</div>
