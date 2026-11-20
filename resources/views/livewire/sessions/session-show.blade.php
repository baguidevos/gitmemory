<div>
    <x-ui.page-header
        :title="'Session — '.($session->branch?->name ?? 'Branche')"
        :subtitle="($session->branch?->repository?->project?->name ?? 'Projet').' · '.($session->objective ?? 'Session de développement')"
    >
        <x-slot:actions>
            @if ($session->status === \App\Domain\Sessions\Enums\SessionStatus::Active)
                <button type="button" wire:click="pause" class="rounded-lg border border-amber-300 bg-amber-50 px-3 py-1.5 text-xs font-medium text-amber-800 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-300">
                    Mettre en pause
                </button>
                <button type="button" wire:click="complete" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-700">
                    Terminer
                </button>
            @elseif ($session->status === \App\Domain\Sessions\Enums\SessionStatus::Paused)
                <button type="button" wire:click="resume" class="rounded-lg bg-sky-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-sky-700">
                    Reprendre
                </button>
                <button type="button" wire:click="complete" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-700">
                    Terminer
                </button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
        <x-ui.stat-card label="Statut" :value="$session->status->value" />
        <x-ui.stat-card label="Durée active" :value="gmdate('H:i:s', $activeSeconds)" tone="success" />
        <x-ui.stat-card label="Durée en pause" :value="gmdate('H:i:s', $pausedSeconds)" tone="warning" />
        <x-ui.stat-card label="Intervalles" :value="$session->intervals->count()" />
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <!-- Résumé structuré -->
        <form wire:submit="saveSummary" class="space-y-4 rounded-xl border border-slate-200 bg-white p-5 lg:col-span-2 dark:border-slate-800 dark:bg-slate-900">
            <h2 class="text-sm font-semibold">Résumé de session</h2>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">Synthèse</label>
                <textarea wire:model="summaryText" rows="3" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950"></textarea>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">Décisions prises (1 par ligne)</label>
                    <textarea wire:model="decisionsText" rows="3" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950"></textarea>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">Problèmes rencontrés (1 par ligne)</label>
                    <textarea wire:model="problemsText" rows="3" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950"></textarea>
                </div>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">Prochaine action</label>
                <input type="text" wire:model="nextAction" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
            </div>
            <div class="flex justify-end">
                <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-medium text-white dark:bg-sky-500 dark:text-slate-950">
                    Enregistrer le résumé
                </button>
            </div>
        </form>

        <!-- Intervalles & Notes -->
        <div class="space-y-5">
            <section class="rounded-xl border border-slate-200 bg-white p-5 text-xs dark:border-slate-800 dark:bg-slate-900">
                <h2 class="mb-3 text-sm font-semibold">Intervalles</h2>
                <div class="space-y-2">
                    @foreach ($session->intervals as $interval)
                        <div wire:key="int-{{ $interval->id }}" class="flex items-center justify-between border-b border-slate-100 pb-2 last:border-0 dark:border-slate-800">
                            <x-ui.status-badge status="active" label="actif" />
                            <span class="font-mono text-[11px] text-slate-500">
                                {{ $interval->started_at->format('H:i:s') }} → {{ $interval->ended_at?->format('H:i:s') ?? 'en cours' }}
                            </span>
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white p-5 text-xs dark:border-slate-800 dark:bg-slate-900">
                <h2 class="mb-3 text-sm font-semibold">Notes associées ({{ $session->notes->count() }})</h2>
                @forelse ($session->notes as $note)
                    <div wire:key="snote-{{ $note->id }}" class="mb-2 border-b border-slate-100 pb-2 last:mb-0 last:border-0 dark:border-slate-800">
                        <p class="font-semibold">{{ $note->title ?? $note->type->value }}</p>
                        <p class="mt-0.5 text-slate-600 dark:text-slate-400">{{ $note->content }}</p>
                    </div>
                @empty
                    <p class="text-slate-500">Aucune note rattachée à cette session.</p>
                @endforelse
            </section>
        </div>
    </div>
</div>
