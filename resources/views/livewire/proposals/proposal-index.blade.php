<div>
    <x-ui.page-header
        title="Propositions IA"
        subtitle="Espace de validation humaine : examinez, approuvez, rejetez ou appliquez les propositions soumises par les agents."
    >
        <x-slot:actions>
            <button type="button" wire:click="expireOverdue" wire:loading.attr="disabled"
                    class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
                Vérifier les expirations
            </button>
        </x-slot:actions>
    </x-ui.page-header>

    <!-- Filtres par statut -->
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-1.5">
            <button type="button" wire:click="$set('status', 'all')"
                    class="rounded-lg px-2.5 py-1 text-xs font-medium {{ $status === 'all' ? 'bg-slate-900 text-white dark:bg-sky-500 dark:text-slate-950' : 'border border-slate-200 bg-white text-slate-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300' }}">
                Toutes
            </button>
            @foreach ($statuses as $s)
                <button type="button" wire:key="pstat-{{ $s->value }}" wire:click="$set('status', '{{ $s->value }}')"
                        class="rounded-lg px-2.5 py-1 text-xs font-medium {{ $status === $s->value ? 'bg-slate-900 text-white dark:bg-sky-500 dark:text-slate-950' : 'border border-slate-200 bg-white text-slate-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300' }}">
                    {{ $s->value }} ({{ $statusCounts[$s->value] ?? 0 }})
                </button>
            @endforeach
        </div>

        <select wire:model.live="type" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-900">
            <option value="">Tous les types</option>
            @foreach ($types as $t)
                <option value="{{ $t->value }}">{{ $t->value }}</option>
            @endforeach
        </select>
    </div>

    @if ($proposals->isEmpty())
        <x-ui.empty-state title="Aucune proposition dans cet état" description="Les propositions soumises par vos agents MCP apparaîtront ici pour revue humaine." />
    @else
        <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="min-w-full divide-y divide-slate-200 text-left text-xs dark:divide-slate-800">
                <thead class="bg-slate-50 text-slate-500 dark:bg-slate-950/60 dark:text-slate-400">
                    <tr>
                        <th class="px-4 py-3 font-semibold">Proposition</th>
                        <th class="px-4 py-3 font-semibold">Type</th>
                        <th class="px-4 py-3 font-semibold">Agent</th>
                        <th class="px-4 py-3 font-semibold">Statut</th>
                        <th class="px-4 py-3 font-semibold">Expiration</th>
                        <th class="px-4 py-3 text-right font-semibold">Créée</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($proposals as $proposal)
                        <tr wire:key="prop-{{ $proposal->id }}" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="px-4 py-3">
                                <a href="{{ route('proposals.show', $proposal) }}" class="font-semibold text-sky-600 hover:underline dark:text-sky-400">
                                    {{ $proposal->title }}
                                </a>
                                <p class="font-mono text-[11px] text-slate-500">{{ $proposal->target_type->value }} · {{ substr($proposal->target_id, 0, 8) }}</p>
                            </td>
                            <td class="px-4 py-3"><x-ui.status-badge :status="$proposal->proposal_type->value" /></td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ $proposal->agentConnection?->agent_key ?? 'local' }}</td>
                            <td class="px-4 py-3"><x-ui.status-badge :status="$proposal->status->value" /></td>
                            <td class="px-4 py-3 text-slate-500">{{ $proposal->expires_at?->diffForHumans() ?? '—' }}</td>
                            <td class="px-4 py-3 text-right text-slate-500">{{ $proposal->created_at->diffForHumans() }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $proposals->links() }}</div>
    @endif
</div>
