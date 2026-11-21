<div>
    <x-ui.page-header title="Historique Git" subtitle="Chronologie paginée des événements techniques Git détectés (hooks, watcher, synchronisations)." />

    <div class="mb-4 flex flex-wrap gap-2">
        <select wire:model.live="repositoryId" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-900">
            <option value="">Tous les repositories</option>
            @foreach ($repositories as $repo)
                <option value="{{ $repo->id }}">{{ $repo->name }}</option>
            @endforeach
        </select>

        <select wire:model.live="eventType" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-900">
            <option value="">Tous les types d'événements</option>
            @foreach ($eventTypes as $type)
                <option value="{{ $type->value }}">{{ $type->value }}</option>
            @endforeach
        </select>
    </div>

    @if ($events->isEmpty())
        <x-ui.empty-state title="Aucun événement Git enregistré" />
    @else
        <div class="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white text-xs dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900">
            @foreach ($events as $event)
                <div wire:key="hist-{{ $event->id }}" class="flex flex-col gap-2 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex flex-wrap items-center gap-2">
                        <x-ui.status-badge :status="$event->event_type->value" />
                        <span class="font-semibold text-slate-900 dark:text-white">{{ $event->repository?->name ?? 'Repository' }}</span>
                        @if ($event->branch)
                            <a href="{{ route('branches.show', $event->branch) }}" class="font-mono text-sky-600 hover:underline dark:text-sky-400">
                                {{ $event->branch->name }}
                            </a>
                        @endif
                        <span class="text-slate-400">· source : {{ is_string($event->payload['source'] ?? null) ? $event->payload['source'] : 'git' }}</span>
                    </div>
                    <span class="text-slate-500">{{ $event->occurred_at->format('Y-m-d H:i:s') }}</span>
                </div>
            @endforeach
        </div>
        <div class="mt-4">{{ $events->links() }}</div>
    @endif
</div>
