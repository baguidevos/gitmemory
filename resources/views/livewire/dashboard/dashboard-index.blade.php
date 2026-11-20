<div>
    <x-ui.page-header
        title="Dashboard"
        subtitle="Vue d'ensemble locale de vos projets Git, sessions actives et propositions IA."
    >
        <x-slot:actions>
            <a href="{{ route('projects.index') }}"
               class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800">
                Découvrir un projet
            </a>
            <a href="{{ route('proposals.index') }}"
               class="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-medium text-white transition hover:bg-slate-800 dark:bg-sky-500 dark:text-slate-950 dark:hover:bg-sky-400">
                Examiner les propositions ({{ $stats['pending_proposals'] }})
            </a>
        </x-slot:actions>
    </x-ui.page-header>

    <!-- Résumé général -->
    <div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
        <x-ui.stat-card label="Projets" :value="$stats['projects']" />
        <x-ui.stat-card label="Repositories" :value="$stats['repositories']" />
        <x-ui.stat-card label="Branches actives" :value="$stats['active_branches']" tone="info" />
        <x-ui.stat-card label="Sessions en cours" :value="$stats['active_sessions']" :tone="$stats['active_sessions'] > 0 ? 'success' : 'neutral'" />
        <x-ui.stat-card label="Tâches ouvertes" :value="$stats['open_tasks']" />
        <x-ui.stat-card label="Propositions en attente" :value="$stats['pending_proposals']" :tone="$stats['pending_proposals'] > 0 ? 'warning' : 'neutral'" />
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <!-- Colonne principale (2/3) -->
        <div class="space-y-6 lg:col-span-2">
            <!-- Sessions actives -->
            <section class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Sessions actives</h2>
                    <a href="{{ route('sessions.index') }}" class="text-xs font-medium text-sky-600 hover:underline dark:text-sky-400">Toutes les sessions</a>
                </div>
                @if ($activeSessions->isEmpty())
                    <x-ui.empty-state title="Aucune session active" description="Démarrez une session depuis un worktree ou une branche pour suivre votre travail." />
                @else
                    <div class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($activeSessions as $entry)
                            @php($session = $entry['session'])
                            <div wire:key="dash-session-{{ $session->id }}" class="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2">
                                        <x-ui.status-badge :status="$session->status->value" />
                                        <span class="truncate text-sm font-medium text-slate-900 dark:text-white">
                                            {{ $session->branch?->name ?? 'Branche inconnue' }}
                                        </span>
                                    </div>
                                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                        {{ $session->branch?->repository?->project?->name }} · Démarrée {{ $session->started_at->diffForHumans() }} · Durée active : {{ gmdate('H:i:s', $entry['active_seconds']) }}
                                    </p>
                                </div>
                                <a href="{{ route('sessions.show', $session) }}"
                                   class="shrink-0 rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">
                                    Consulter
                                </a>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>

            <!-- Reprise du travail -->
            <section class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Reprise du travail — Branches récentes</h2>
                    <a href="{{ route('branches.index') }}" class="text-xs font-medium text-sky-600 hover:underline dark:text-sky-400">Explorer les branches</a>
                </div>
                @if ($recentBranches->isEmpty())
                    <x-ui.empty-state title="Aucune branche suivie" description="Découvrez un dépôt Git local pour alimenter votre espace de travail." />
                @else
                    <div class="grid gap-3 sm:grid-cols-2">
                        @foreach ($recentBranches as $branch)
                            <a wire:key="dash-branch-{{ $branch->id }}" href="{{ route('branches.show', $branch) }}"
                               class="group rounded-lg border border-slate-200 p-3.5 transition hover:border-sky-400 dark:border-slate-800 dark:hover:border-sky-500/60">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="truncate font-mono text-xs font-semibold text-slate-900 group-hover:text-sky-600 dark:text-white dark:group-hover:text-sky-400">
                                        {{ $branch->name }}
                                    </span>
                                    <x-ui.status-badge :status="$branch->status->value" />
                                </div>
                                <p class="mt-1 truncate text-xs text-slate-500 dark:text-slate-400">
                                    {{ $branch->repository?->project?->name }} / {{ $branch->repository?->name }}
                                </p>
                                <div class="mt-2.5 flex items-center gap-3 text-[11px] text-slate-500 dark:text-slate-400">
                                    <span>{{ $branch->latestMemoryVersion !== null ? 'Mémoire v'.$branch->latestMemoryVersion->version : 'Sans mémoire' }}</span>
                                    <span>·</span>
                                    <span>{{ $branch->open_tasks_count }} tâche(s)</span>
                                </div>
                            </a>
                        @endforeach
                    </div>
                @endif
            </section>
        </div>

        <!-- Colonne latérale (1/3) -->
        <div class="space-y-6">
            <!-- Propositions IA en attente -->
            <section class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Propositions en attente</h2>
                    <a href="{{ route('proposals.index') }}" class="text-xs font-medium text-sky-600 hover:underline dark:text-sky-400">Tout voir</a>
                </div>
                @if ($pendingProposals->isEmpty())
                    <p class="text-xs text-slate-500 dark:text-slate-400">Aucune proposition IA en attente de validation.</p>
                @else
                    <div class="space-y-2.5">
                        @foreach ($pendingProposals as $proposal)
                            <a wire:key="dash-prop-{{ $proposal->id }}" href="{{ route('proposals.show', $proposal) }}"
                               class="block rounded-lg border border-amber-200/80 bg-amber-50/50 p-3 transition hover:border-amber-400 dark:border-amber-900/50 dark:bg-amber-950/20 dark:hover:border-amber-700">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="truncate text-xs font-semibold text-slate-900 dark:text-white">{{ $proposal->title }}</span>
                                    <x-ui.status-badge :status="$proposal->proposal_type->value" />
                                </div>
                                <p class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">
                                    {{ $proposal->agentConnection?->agent_key ?? 'Agent local' }} · {{ $proposal->created_at->diffForHumans() }}
                                </p>
                            </a>
                        @endforeach
                    </div>
                @endif
            </section>

            <!-- Activité récente -->
            <section class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Activité récente</h2>
                    <a href="{{ route('history.index') }}" class="text-xs font-medium text-sky-600 hover:underline dark:text-sky-400">Historique</a>
                </div>
                <div class="space-y-2.5 text-xs">
                    @forelse ($recentGitEvents as $event)
                        <div wire:key="dash-ev-{{ $event->id }}" class="flex items-start justify-between gap-2 border-b border-slate-100 pb-2 last:border-0 last:pb-0 dark:border-slate-800">
                            <div class="min-w-0">
                                <span class="font-medium text-slate-800 dark:text-slate-200">{{ $event->event_type->value }}</span>
                                <span class="text-slate-500 dark:text-slate-400"> · {{ $event->repository?->name }}</span>
                            </div>
                            <span class="shrink-0 text-[11px] text-slate-400">{{ $event->occurred_at->diffForHumans() }}</span>
                        </div>
                    @empty
                        <p class="text-slate-500 dark:text-slate-400">Aucun événement Git récent.</p>
                    @endforelse
                </div>

                @if ($recentAgentActivities->isNotEmpty())
                    <div class="mt-4 border-t border-slate-200 pt-3 dark:border-slate-800">
                        <p class="mb-2 text-[11px] font-semibold uppercase tracking-wider text-slate-400">Agents MCP</p>
                        <div class="space-y-1.5 text-xs">
                            @foreach ($recentAgentActivities as $activity)
                                <div wire:key="dash-act-{{ $activity->id }}" class="flex items-center justify-between gap-2">
                                    <span class="truncate font-mono text-[11px] text-slate-700 dark:text-slate-300">{{ $activity->target_name }}</span>
                                    <x-ui.status-badge :status="$activity->status->value" />
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </section>
        </div>
    </div>
</div>
