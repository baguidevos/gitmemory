<div>
    <x-ui.page-header title="Sessions de développement" subtitle="Suivi des sessions actives, en pause et terminées avec durées calculées par SessionDurationService." />

    <!-- Démarrer une session -->
    <form wire:submit="startNewSession" class="mb-5 grid gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:grid-cols-12 dark:border-slate-800 dark:bg-slate-900">
        <select wire:model="startWorktreeId" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs sm:col-span-5 dark:border-slate-700 dark:bg-slate-950">
            <option value="">Sélectionner un worktree...</option>
            @foreach ($worktrees as $wt)
                <option value="{{ $wt->id }}">{{ $wt->repository?->name }} — {{ $wt->branch?->name ?? \App\Support\DisplayPathFormatter::shorten($wt->path) }}</option>
            @endforeach
        </select>
        <input type="text" wire:model="startObjective" placeholder="Objectif de la session (optionnel)"
               class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs sm:col-span-5 dark:border-slate-700 dark:bg-slate-950">
        <button type="submit" class="rounded-lg bg-slate-900 px-3 py-2 text-xs font-medium text-white sm:col-span-2 dark:bg-sky-500 dark:text-slate-950">
            Démarrer
        </button>
    </form>

    <div class="mb-4">
        <select wire:model.live="status" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-900">
            <option value="">Tous les statuts</option>
            @foreach ($statuses as $s)
                <option value="{{ $s->value }}">{{ $s->value }}</option>
            @endforeach
        </select>
    </div>

    @if ($sessions->isEmpty())
        <x-ui.empty-state title="Aucune session enregistrée" />
    @else
        <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="min-w-full divide-y divide-slate-200 text-left text-xs dark:divide-slate-800">
                <thead class="bg-slate-50 text-slate-500 dark:bg-slate-950/60 dark:text-slate-400">
                    <tr>
                        <th class="px-4 py-3 font-semibold">Statut</th>
                        <th class="px-4 py-3 font-semibold">Branche / Projet</th>
                        <th class="px-4 py-3 font-semibold">Origine</th>
                        <th class="px-4 py-3 font-semibold">Durée active</th>
                        <th class="px-4 py-3 font-semibold">Pause</th>
                        <th class="px-4 py-3 text-right font-semibold">Démarrée</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($sessions as $session)
                        <tr wire:key="sess-{{ $session->id }}" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="px-4 py-3"><x-ui.status-badge :status="$session->status->value" /></td>
                            <td class="px-4 py-3">
                                <a href="{{ route('sessions.show', $session) }}" class="font-mono font-semibold text-sky-600 hover:underline dark:text-sky-400">
                                    {{ $session->branch?->name ?? 'Branche' }}
                                </a>
                                <p class="text-[11px] text-slate-500">{{ $session->branch?->repository?->project?->name }}</p>
                            </td>
                            <td class="px-4 py-3"><x-ui.status-badge :status="$session->initiated_by ?? 'human'" /></td>
                            <td class="px-4 py-3 font-mono">{{ gmdate('H:i:s', $durations[$session->id]['active'] ?? 0) }}</td>
                            <td class="px-4 py-3 font-mono text-slate-500">{{ gmdate('H:i:s', $durations[$session->id]['paused'] ?? 0) }}</td>
                            <td class="px-4 py-3 text-right text-slate-500">{{ $session->started_at->diffForHumans() }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $sessions->links() }}</div>
    @endif
</div>
