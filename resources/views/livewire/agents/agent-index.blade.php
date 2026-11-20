<div>
    <x-ui.page-header title="Agents & Activité MCP" subtitle="Connexions MCP connues et journal d'activité sans exposition de tokens." />

    <!-- Connexions -->
    <section class="mb-6 rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <h2 class="mb-3 text-sm font-semibold">Connexions d'agents ({{ $connections->count() }})</h2>
        @if ($connections->isEmpty())
            <x-ui.empty-state title="Aucune connexion agent enregistrée" description="Connectez un client MCP (Claude Code, Cursor, Codex...) via STDIO ou /mcp." />
        @else
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($connections as $connection)
                    <div wire:key="agent-{{ $connection->id }}" class="rounded-lg border border-slate-200 p-3.5 text-xs dark:border-slate-800">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-mono font-semibold text-slate-900 dark:text-white">{{ $connection->agent_key }}</span>
                            <x-ui.status-badge :status="$connection->transport->value" />
                        </div>
                        <p class="mt-1 text-slate-500">{{ $connection->client_name ?? 'Client MCP' }}</p>
                        <p class="mt-2 text-[11px] text-slate-400">
                            {{ $connection->activity_logs_count }} opération(s) · Vu {{ $connection->last_seen_at?->diffForHumans() ?? 'jamais' }}
                        </p>
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    <!-- Filtres activité -->
    <div class="mb-4 flex flex-wrap gap-2">
        <select wire:model.live="connectionId" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-900">
            <option value="">Tous les agents</option>
            @foreach ($connections as $conn)
                <option value="{{ $conn->id }}">{{ $conn->agent_key }} ({{ $conn->transport->value }})</option>
            @endforeach
        </select>
        <select wire:model.live="status" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-900">
            <option value="">Tous les résultats</option>
            <option value="success">success</option>
            <option value="failure">failure</option>
        </select>
    </div>

    <!-- Journal d'activité -->
    @if ($activities->isEmpty())
        <x-ui.empty-state title="Aucune activité MCP enregistrée" />
    @else
        <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="min-w-full divide-y divide-slate-200 text-left text-xs dark:divide-slate-800">
                <thead class="bg-slate-50 text-slate-500 dark:bg-slate-950/60 dark:text-slate-400">
                    <tr>
                        <th class="px-4 py-3 font-semibold">Agent</th>
                        <th class="px-4 py-3 font-semibold">Opération</th>
                        <th class="px-4 py-3 font-semibold">Type</th>
                        <th class="px-4 py-3 font-semibold">Résultat</th>
                        <th class="px-4 py-3 font-semibold">Durée</th>
                        <th class="px-4 py-3 text-right font-semibold">Date</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($activities as $activity)
                        <tr wire:key="act-{{ $activity->id }}">
                            <td class="px-4 py-3 font-mono text-slate-700 dark:text-slate-300">{{ $activity->connection?->agent_key ?? '—' }}</td>
                            <td class="px-4 py-3 font-mono font-semibold text-slate-900 dark:text-white">{{ $activity->target_name }}</td>
                            <td class="px-4 py-3 text-slate-500">{{ $activity->activity_type->value }}</td>
                            <td class="px-4 py-3">
                                <x-ui.status-badge :status="$activity->status->value" />
                                @if ($activity->error_code)
                                    <span class="ml-1 font-mono text-[11px] text-rose-600 dark:text-rose-400">{{ $activity->error_code }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 font-mono text-slate-500">{{ $activity->duration_ms }} ms</td>
                            <td class="px-4 py-3 text-right text-slate-500">{{ $activity->created_at->format('Y-m-d H:i:s') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $activities->links() }}</div>
    @endif
</div>
