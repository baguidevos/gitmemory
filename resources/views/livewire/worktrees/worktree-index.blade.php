<div>
    <x-ui.page-header
        title="Worktrees"
        subtitle="Espaces de travail Git détectés localement et démarrage rapide de session."
    />

    @if ($worktrees->isEmpty())
        <x-ui.empty-state title="Aucun worktree détecté" description="Découvrez un projet Git pour lister ses worktrees." />
    @else
        <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="min-w-full divide-y divide-slate-200 text-left text-xs dark:divide-slate-800">
                <thead class="bg-slate-50 text-slate-500 dark:bg-slate-950/60 dark:text-slate-400">
                    <tr>
                        <th class="px-4 py-3 font-semibold">Chemin</th>
                        <th class="px-4 py-3 font-semibold">Repository</th>
                        <th class="px-4 py-3 font-semibold">Branche</th>
                        <th class="px-4 py-3 font-semibold">Session active</th>
                        <th class="px-4 py-3 text-right font-semibold">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($worktrees as $worktree)
                        @php($activeSession = $worktree->sessions->first())
                        <tr wire:key="wt-{{ $worktree->id }}">
                            <td class="px-4 py-3">
                                <span class="font-mono text-slate-900 dark:text-white">{{ \App\Support\DisplayPathFormatter::shorten($worktree->path) }}</span>
                                @if ($worktree->is_primary)
                                    <span class="ml-1.5 rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">principal</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">
                                {{ $worktree->repository?->project?->name }} / {{ $worktree->repository?->name }}
                            </td>
                            <td class="px-4 py-3 font-mono text-slate-700 dark:text-slate-300">
                                @if ($worktree->branch)
                                    <a href="{{ route('branches.show', $worktree->branch) }}" class="text-sky-600 hover:underline dark:text-sky-400">
                                        {{ $worktree->branch->name }}
                                    </a>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @if ($activeSession)
                                    <a href="{{ route('sessions.show', $activeSession) }}" class="text-emerald-600 hover:underline dark:text-emerald-400">
                                        Active ({{ $activeSession->started_at->diffForHumans() }})
                                    </a>
                                @else
                                    <span class="text-slate-400">Aucune</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                @if ($activeSession)
                                    <a href="{{ route('sessions.show', $activeSession) }}"
                                       class="rounded-md border border-emerald-300 px-2.5 py-1 font-medium text-emerald-700 hover:bg-emerald-50 dark:border-emerald-800 dark:text-emerald-300">
                                        Ouvrir la session
                                    </a>
                                @else
                                    <button type="button" wire:click="startSessionForWorktree('{{ $worktree->id }}')" wire:loading.attr="disabled"
                                            class="rounded-md bg-slate-900 px-2.5 py-1 font-medium text-white hover:bg-slate-800 disabled:opacity-50 dark:bg-sky-500 dark:text-slate-950">
                                        Démarrer session
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">
            {{ $worktrees->links() }}
        </div>
    @endif
</div>
