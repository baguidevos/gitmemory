<div>
    <x-ui.page-header title="Tâches" subtitle="Suivi transversal des tâches sur l'ensemble de vos branches." />

    <!-- Création rapide -->
    <form wire:submit="createTask" class="mb-5 grid gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:grid-cols-12 dark:border-slate-800 dark:bg-slate-900">
        <select wire:model="createBranchId" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs sm:col-span-3 dark:border-slate-700 dark:bg-slate-950">
            <option value="">Choisir une branche...</option>
            @foreach ($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->repository?->name }} / {{ $branch->name }}</option>
            @endforeach
        </select>
        <input type="text" wire:model="createTitle" placeholder="Titre de la tâche..."
               class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs sm:col-span-4 dark:border-slate-700 dark:bg-slate-950">
        <input type="text" wire:model="createDescription" placeholder="Description (optionnelle)"
               class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs sm:col-span-2 dark:border-slate-700 dark:bg-slate-950">
        <select wire:model="createPriority" class="rounded-lg border border-slate-300 bg-white px-2 py-2 text-xs sm:col-span-1 dark:border-slate-700 dark:bg-slate-950">
            @foreach ($priorities as $p)
                <option value="{{ $p->value }}">{{ $p->value }}</option>
            @endforeach
        </select>
        <button type="submit" class="rounded-lg bg-slate-900 px-3 py-2 text-xs font-medium text-white sm:col-span-2 dark:bg-sky-500 dark:text-slate-950">
            Créer
        </button>
    </form>

    <!-- Filtres + bascule vue -->
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-2">
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Rechercher..."
                   class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-900">
            <select wire:model.live="status" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-900">
                <option value="">Tous les statuts</option>
                @foreach ($statuses as $s)
                    <option value="{{ $s->value }}">{{ $s->value }}</option>
                @endforeach
            </select>
            <select wire:model.live="priority" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-900">
                <option value="">Toutes priorités</option>
                @foreach ($priorities as $p)
                    <option value="{{ $p->value }}">{{ $p->value }}</option>
                @endforeach
            </select>
        </div>
        <div class="inline-flex rounded-lg border border-slate-200 bg-white p-0.5 text-xs dark:border-slate-700 dark:bg-slate-900">
            <button type="button" wire:click="$set('viewMode', 'list')" class="rounded-md px-2.5 py-1 {{ $viewMode === 'list' ? 'bg-slate-900 text-white dark:bg-sky-500 dark:text-slate-950' : '' }}">Liste</button>
            <button type="button" wire:click="$set('viewMode', 'board')" class="rounded-md px-2.5 py-1 {{ $viewMode === 'board' ? 'bg-slate-900 text-white dark:bg-sky-500 dark:text-slate-950' : '' }}">Colonnes</button>
        </div>
    </div>

    @if ($tasks->isEmpty())
        <x-ui.empty-state title="Aucune tâche correspondante" />
    @elseif ($viewMode === 'board')
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($statuses as $colStatus)
                <div wire:key="col-{{ $colStatus->value }}" class="rounded-xl border border-slate-200 bg-slate-100/60 p-3 dark:border-slate-800 dark:bg-slate-900/60">
                    <div class="mb-3 flex items-center justify-between">
                        <x-ui.status-badge :status="$colStatus->value" />
                        <span class="text-xs text-slate-400">{{ $tasks->where('status', $colStatus)->count() }}</span>
                    </div>
                    <div class="space-y-2">
                        @foreach ($tasks->where('status', $colStatus) as $task)
                            <div wire:key="board-task-{{ $task->id }}" class="rounded-lg border border-slate-200 bg-white p-3 text-xs dark:border-slate-800 dark:bg-slate-900">
                                <p class="font-semibold text-slate-900 dark:text-white">{{ $task->title }}</p>
                                <p class="mt-1 truncate font-mono text-[11px] text-slate-500">{{ $task->branch?->name }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    @else
        <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="min-w-full divide-y divide-slate-200 text-left text-xs dark:divide-slate-800">
                <thead class="bg-slate-50 text-slate-500 dark:bg-slate-950/60 dark:text-slate-400">
                    <tr>
                        <th class="px-4 py-3 font-semibold">Tâche</th>
                        <th class="px-4 py-3 font-semibold">Branche</th>
                        <th class="px-4 py-3 font-semibold">Priorité</th>
                        <th class="px-4 py-3 font-semibold">Origine</th>
                        <th class="px-4 py-3 font-semibold">Statut</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($tasks as $task)
                        <tr wire:key="task-{{ $task->id }}">
                            <td class="px-4 py-3">
                                <p class="font-semibold text-slate-900 dark:text-white">{{ $task->title }}</p>
                                @if ($task->description)
                                    <p class="mt-0.5 text-slate-500 dark:text-slate-400">{{ $task->description }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3 font-mono">
                                @if ($task->branch)
                                    <a href="{{ route('branches.show', $task->branch) }}" class="text-sky-600 hover:underline dark:text-sky-400">{{ $task->branch->name }}</a>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @if ($task->priority)
                                    <x-ui.status-badge :status="$task->priority->value" />
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <x-ui.status-badge :status="$task->source->value" />
                            </td>
                            <td class="px-4 py-3">
                                <select wire:change="updateStatus('{{ $task->id }}', $event.target.value)"
                                        class="rounded-md border border-slate-300 bg-white px-2 py-1 text-xs dark:border-slate-700 dark:bg-slate-950">
                                    @foreach ($statuses as $s)
                                        <option value="{{ $s->value }}" @selected($task->status === $s)>{{ $s->value }}</option>
                                    @endforeach
                                </select>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $tasks->links() }}</div>
    @endif
</div>
