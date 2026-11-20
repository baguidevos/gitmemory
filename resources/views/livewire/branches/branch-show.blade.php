<div>
    <x-ui.page-header
        :title="$branch->name"
        :subtitle="($branch->repository?->project?->name ?? 'Projet').' / '.($branch->repository?->name ?? 'Repository')"
    >
        <x-slot:actions>
            <button type="button" wire:click="prepareResume" wire:loading.attr="disabled"
                    class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
                Préparer la reprise
            </button>
            <button type="button" wire:click="startSession" wire:loading.attr="disabled"
                    class="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-slate-800 dark:bg-sky-500 dark:text-slate-950">
                Démarrer session
            </button>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($pendingProposals->isNotEmpty())
        <div class="mb-5 flex items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-800 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-300">
            <span>{{ $pendingProposals->count() }} proposition(s) IA en attente de validation pour cette branche.</span>
            <a href="{{ route('proposals.index', ['status' => 'pending']) }}" class="font-semibold underline">Examiner</a>
        </div>
    @endif

    @if ($resumeContext !== null)
        <section class="mb-5 rounded-xl border border-sky-200 bg-sky-50/70 p-4 text-xs dark:border-sky-900/60 dark:bg-sky-950/30">
            <div class="mb-2 flex items-center justify-between">
                <h2 class="font-semibold text-sky-900 dark:text-sky-200">Contexte de reprise préparé</h2>
                <button type="button" wire:click="$set('resumeContext', null)" class="text-sky-700 hover:underline dark:text-sky-300">Fermer</button>
            </div>
            <p class="text-slate-700 dark:text-slate-300">
                <strong>Prochaine action :</strong> {{ is_string($resumeContext['memory']['next_action'] ?? null) ? $resumeContext['memory']['next_action'] : 'Non définie' }}
            </p>
            <p class="mt-1 text-slate-600 dark:text-slate-400">
                Tâches ouvertes : {{ is_array($resumeContext['open_tasks'] ?? null) ? count($resumeContext['open_tasks']) : 0 }} ·
                Notes récentes : {{ is_array($resumeContext['recent_notes'] ?? null) ? count($resumeContext['recent_notes']) : 0 }} ·
                Commits récents : {{ is_array($resumeContext['recent_commits'] ?? null) ? count($resumeContext['recent_commits']) : 0 }}
            </p>
        </section>
    @endif

    <!-- Navigation par onglets -->
    <div class="mb-5 flex flex-wrap gap-1.5 border-b border-slate-200 pb-3 dark:border-slate-800">
        @foreach ([
            'overview' => 'Overview',
            'memory' => 'Mémoire (v'.$expectedVersion.')',
            'tasks' => 'Tâches ('.$tasks->count().')',
            'notes' => 'Notes ('.$notes->count().')',
            'commits' => 'Commits ('.$commits->count().')',
            'events' => 'Événements ('.$gitEvents->count().')',
            'sessions' => 'Sessions ('.$sessions->count().')',
        ] as $tabKey => $tabLabel)
            <button type="button" wire:click="$set('tab', '{{ $tabKey }}')"
                    class="rounded-lg px-3 py-1.5 text-xs font-medium transition {{ $tab === $tabKey ? 'bg-slate-900 text-white dark:bg-sky-500 dark:text-slate-950' : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800' }}">
                {{ $tabLabel }}
            </button>
        @endforeach
    </div>

    <!-- Onglet Overview -->
    @if ($tab === 'overview')
        <div class="grid gap-5 lg:grid-cols-3">
            <div class="space-y-4 rounded-xl border border-slate-200 bg-white p-5 lg:col-span-2 dark:border-slate-800 dark:bg-slate-900">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-semibold">Mémoire technique courante</h2>
                    <x-ui.status-badge :status="$branch->status->value" />
                </div>
                @if ($currentMemory === null)
                    <x-ui.empty-state title="Aucune mémoire technique" description="Utilisez l'onglet Mémoire pour documenter l'objectif et l'état de cette branche." />
                @else
                    <dl class="space-y-3 text-xs">
                        <div>
                            <dt class="font-semibold text-slate-500 dark:text-slate-400">Objectif</dt>
                            <dd class="mt-0.5 text-slate-900 dark:text-slate-100">{{ $currentMemory->content->objective ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="font-semibold text-slate-500 dark:text-slate-400">État actuel</dt>
                            <dd class="mt-0.5 whitespace-pre-line text-slate-800 dark:text-slate-200">{{ $currentMemory->content->currentState ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="font-semibold text-slate-500 dark:text-slate-400">Prochaine action</dt>
                            <dd class="mt-0.5 text-sky-700 dark:text-sky-300">{{ $currentMemory->content->nextAction ?? '—' }}</dd>
                        </div>
                    </dl>
                @endif
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-5 text-xs dark:border-slate-800 dark:bg-slate-900">
                <h2 class="mb-3 text-sm font-semibold">Métadonnées Git</h2>
                <dl class="space-y-2">
                    <div class="flex justify-between gap-2">
                        <dt class="text-slate-500">HEAD</dt>
                        <dd class="font-mono">{{ $branch->head_commit ? substr($branch->head_commit, 0, 8) : '—' }}</dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="text-slate-500">Version mémoire</dt>
                        <dd>v{{ $expectedVersion }}</dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="text-slate-500">Dernière détection</dt>
                        <dd>{{ $branch->last_seen_at?->diffForHumans() ?? '—' }}</dd>
                    </div>
                </dl>
            </div>
        </div>
    @endif

    <!-- Onglet Mémoire (consultation, édition optimiste expectedVersion & historique) -->
    @if ($tab === 'memory')
        <div class="grid gap-6 lg:grid-cols-3">
            <form wire:submit="saveMemory" class="space-y-4 rounded-xl border border-slate-200 bg-white p-5 lg:col-span-2 dark:border-slate-800 dark:bg-slate-900">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-semibold">Éditer la mémoire (version attendue : v{{ $expectedVersion }})</h2>
                    <select wire:model="memoryStatus"
                            class="rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-xs dark:border-slate-700 dark:bg-slate-950">
                        @foreach ($branchStatuses as $branchStatus)
                            <option value="{{ $branchStatus->value }}">{{ $branchStatus->value }}</option>
                        @endforeach
                    </select>
                </div>

                @error('memoryObjective')
                    <div class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-700 dark:border-rose-900/60 dark:bg-rose-950/50 dark:text-rose-300">{{ $message }}</div>
                @enderror

                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">Objectif</label>
                    <input type="text" wire:model="memoryObjective"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">Description technique</label>
                    <textarea wire:model="memoryDescription" rows="3"
                              class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950"></textarea>
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">État actuel</label>
                    <textarea wire:model="memoryCurrentState" rows="2"
                              class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950"></textarea>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">Travail accompli (1 par ligne)</label>
                        <textarea wire:model="memoryCompletedWork" rows="3"
                                  class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950"></textarea>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">Décisions techniques (1 par ligne)</label>
                        <textarea wire:model="memoryTechnicalDecisions" rows="3"
                                  class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950"></textarea>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">Problèmes connus (1 par ligne)</label>
                        <textarea wire:model="memoryKnownIssues" rows="3"
                                  class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950"></textarea>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">Travail restant (1 par ligne)</label>
                        <textarea wire:model="memoryRemainingWork" rows="3"
                                  class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950"></textarea>
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">Prochaine action</label>
                        <input type="text" wire:model="memoryNextAction"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">Motif de révision</label>
                        <input type="text" wire:model="memoryChangeReason" placeholder="Optionnel"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                    </div>
                </div>

                <div class="flex justify-end">
                    <button type="submit" wire:loading.attr="disabled"
                            class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-medium text-white hover:bg-slate-800 dark:bg-sky-500 dark:text-slate-950">
                        Enregistrer une nouvelle version
                    </button>
                </div>
            </form>

            <!-- Historique des versions -->
            <section class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                <h2 class="mb-3 text-sm font-semibold">Historique des versions</h2>
                <div class="space-y-3 text-xs">
                    @forelse ($memoryVersions as $version)
                        <div wire:key="mem-ver-{{ $version->id }}" class="rounded-lg border border-slate-100 p-3 dark:border-slate-800">
                            <div class="flex items-center justify-between">
                                <span class="font-semibold">v{{ $version->version }}</span>
                                <x-ui.status-badge :status="$version->source->value" />
                            </div>
                            <p class="mt-1 text-slate-600 dark:text-slate-400">{{ $version->change_reason ?? 'Mise à jour' }}</p>
                            <p class="mt-1 text-[11px] text-slate-400">{{ $version->created_at->diffForHumans() }}</p>
                        </div>
                    @empty
                        <p class="text-slate-500">Aucune version enregistrée.</p>
                    @endforelse
                </div>
            </section>
        </div>
    @endif

    <!-- Onglet Tâches -->
    @if ($tab === 'tasks')
        <div class="space-y-5">
            <form wire:submit="addTask" class="grid gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:grid-cols-12 dark:border-slate-800 dark:bg-slate-900">
                <input type="text" wire:model="newTaskTitle" placeholder="Nouvelle tâche..."
                       class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs sm:col-span-5 dark:border-slate-700 dark:bg-slate-950">
                <input type="text" wire:model="newTaskDescription" placeholder="Description (optionnelle)"
                       class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs sm:col-span-4 dark:border-slate-700 dark:bg-slate-950">
                <select wire:model="newTaskPriority"
                        class="rounded-lg border border-slate-300 bg-white px-2 py-2 text-xs sm:col-span-1 dark:border-slate-700 dark:bg-slate-950">
                    @foreach ($taskPriorities as $priority)
                        <option value="{{ $priority->value }}">{{ $priority->value }}</option>
                    @endforeach
                </select>
                <button type="submit" class="rounded-lg bg-slate-900 px-3 py-2 text-xs font-medium text-white sm:col-span-2 dark:bg-sky-500 dark:text-slate-950">
                    Ajouter
                </button>
            </form>

            <div class="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900">
                @forelse ($tasks as $task)
                    <div wire:key="br-task-{{ $task->id }}" class="flex flex-col gap-2 p-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <p class="text-xs font-semibold text-slate-900 dark:text-white">{{ $task->title }}</p>
                            @if ($task->description)
                                <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ $task->description }}</p>
                            @endif
                        </div>
                        <div class="flex items-center gap-2">
                            <x-ui.status-badge :status="$task->source->value" />
                            <select wire:change="setTaskStatus('{{ $task->id }}', $event.target.value)"
                                    class="rounded-md border border-slate-300 bg-white px-2 py-1 text-xs dark:border-slate-700 dark:bg-slate-950">
                                @foreach ($taskStatuses as $taskStatus)
                                    <option value="{{ $taskStatus->value }}" @selected($task->status === $taskStatus)>{{ $taskStatus->value }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                @empty
                    <div class="p-6 text-center text-xs text-slate-500">Aucune tâche sur cette branche.</div>
                @endforelse
            </div>
        </div>
    @endif

    <!-- Onglet Notes -->
    @if ($tab === 'notes')
        <div class="space-y-5">
            <form wire:submit="addNote" class="space-y-3 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                <div class="grid gap-3 sm:grid-cols-3">
                    <input type="text" wire:model="newNoteTitle" placeholder="Titre (optionnel)"
                           class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs sm:col-span-2 dark:border-slate-700 dark:bg-slate-950">
                    <select wire:model="newNoteType"
                            class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950">
                        @foreach ($noteTypes as $noteType)
                            <option value="{{ $noteType->value }}">{{ $noteType->value }}</option>
                        @endforeach
                    </select>
                </div>
                <textarea wire:model="newNoteContent" rows="3" placeholder="Contenu de la note..."
                          class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950"></textarea>
                <div class="flex justify-end">
                    <button type="submit" class="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-medium text-white dark:bg-sky-500 dark:text-slate-950">
                        Enregistrer la note
                    </button>
                </div>
            </form>

            <div class="space-y-3">
                @forelse ($notes as $note)
                    <article wire:key="br-note-{{ $note->id }}" class="rounded-xl border border-slate-200 bg-white p-4 text-xs dark:border-slate-800 dark:bg-slate-900">
                        <div class="mb-1.5 flex items-center justify-between gap-2">
                            <span class="font-semibold text-slate-900 dark:text-white">{{ $note->title ?? 'Note' }}</span>
                            <div class="flex items-center gap-1.5">
                                <x-ui.status-badge :status="$note->type->value" />
                                <x-ui.status-badge :status="$note->source->value" />
                            </div>
                        </div>
                        <p class="whitespace-pre-line text-slate-700 dark:text-slate-300">{{ $note->content }}</p>
                        <p class="mt-2 text-[11px] text-slate-400">{{ $note->created_at->diffForHumans() }}</p>
                    </article>
                @empty
                    <x-ui.empty-state title="Aucune note sur cette branche" />
                @endforelse
            </div>
        </div>
    @endif

    <!-- Onglet Commits -->
    @if ($tab === 'commits')
        <div class="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white text-xs dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900">
            @forelse ($commits as $commit)
                <div wire:key="br-commit-{{ $commit->id }}" class="flex items-center justify-between gap-3 p-4">
                    <div class="min-w-0">
                        <p class="truncate font-medium text-slate-900 dark:text-white">{{ $commit->message }}</p>
                        <p class="mt-0.5 text-[11px] text-slate-500">{{ $commit->author_name }} · {{ $commit->committed_at?->diffForHumans() }}</p>
                    </div>
                    <span class="shrink-0 font-mono text-[11px] text-slate-500">{{ substr($commit->hash, 0, 8) }}</span>
                </div>
            @empty
                <div class="p-6 text-center text-slate-500">Aucun commit indexé sur cette branche.</div>
            @endforelse
        </div>
    @endif

    <!-- Onglet Événements -->
    @if ($tab === 'events')
        <div class="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white text-xs dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900">
            @forelse ($gitEvents as $event)
                <div wire:key="br-ev-{{ $event->id }}" class="flex items-center justify-between gap-3 p-4">
                    <span class="font-medium">{{ $event->event_type->value }}</span>
                    <span class="text-slate-400">{{ $event->occurred_at->diffForHumans() }}</span>
                </div>
            @empty
                <div class="p-6 text-center text-slate-500">Aucun événement Git pour cette branche.</div>
            @endforelse
        </div>
    @endif

    <!-- Onglet Sessions -->
    @if ($tab === 'sessions')
        <div class="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white text-xs dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900">
            @forelse ($sessions as $session)
                <a wire:key="br-sess-{{ $session->id }}" href="{{ route('sessions.show', $session) }}"
                   class="flex items-center justify-between gap-3 p-4 hover:bg-slate-50 dark:hover:bg-slate-800/40">
                    <div>
                        <x-ui.status-badge :status="$session->status->value" />
                        <span class="ml-2 text-slate-700 dark:text-slate-300">{{ $session->objective ?? 'Session de développement' }}</span>
                    </div>
                    <span class="text-slate-400">{{ $session->started_at->diffForHumans() }}</span>
                </a>
            @empty
                <div class="p-6 text-center text-slate-500">Aucune session sur cette branche.</div>
            @endforelse
        </div>
    @endif
</div>
