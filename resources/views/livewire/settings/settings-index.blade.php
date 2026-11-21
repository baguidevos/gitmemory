<div>
    <x-ui.page-header title="Paramètres & Diagnostic" subtitle="Configuration active, mises à jour silencieuses et état réel des dépendances Desktop." />

    <!-- Diagnostic Desktop & Dépendances -->
    <section class="mb-6 rounded-xl border border-slate-200 bg-white p-5 text-xs dark:border-slate-800 dark:bg-slate-900">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Diagnostic Desktop & Runtime</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400">Vérifications réelles de l'environnement local (aucun secret exposé).</p>
            </div>
            <div class="flex items-center gap-2" x-data="{ copied: false }">
                <button type="button" wire:click="toggleDiagnosticReport"
                        class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">
                    {{ $showDiagnosticReport ? 'Masquer le rapport' : 'Afficher le rapport' }}
                </button>
                <button type="button"
                        @click="navigator.clipboard?.writeText(@js($diagnosticReportText)); copied = true; setTimeout(() => copied = false, 2500)"
                        class="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-slate-800 dark:bg-sky-500 dark:text-slate-950">
                    <span x-show="!copied">Copier le rapport (sans secrets)</span>
                    <span x-show="copied" style="display: none;">Copié !</span>
                </button>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-xs dark:divide-slate-800">
                <thead class="bg-slate-50 text-slate-500 dark:bg-slate-950/60 dark:text-slate-400">
                    <tr>
                        <th class="px-3 py-2 font-semibold">Composant</th>
                        <th class="px-3 py-2 font-semibold">État</th>
                        <th class="px-3 py-2 font-semibold">Détails</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    <tr>
                        <td class="px-3 py-2.5 font-semibold">Application</td>
                        <td class="px-3 py-2.5"><x-ui.status-badge status="active" :label="'v'.$diagnostics['application']['version']" /></td>
                        <td class="px-3 py-2.5 font-mono text-slate-600 dark:text-slate-300">{{ $diagnostics['application']['env'] }} · {{ $diagnostics['application']['os'] }}</td>
                    </tr>
                    <tr>
                        <td class="px-3 py-2.5 font-semibold">NativePHP Desktop</td>
                        <td class="px-3 py-2.5"><x-ui.status-badge :status="$diagnostics['nativephp']['running'] ? 'active' : 'info'" :label="$diagnostics['nativephp']['mode']" /></td>
                        <td class="px-3 py-2.5 font-mono text-slate-600 dark:text-slate-300">{{ $diagnostics['nativephp']['version'] }}</td>
                    </tr>
                    <tr>
                        <td class="px-3 py-2.5 font-semibold">PHP</td>
                        <td class="px-3 py-2.5"><x-ui.status-badge status="active" label="disponible" /></td>
                        <td class="px-3 py-2.5 font-mono text-slate-600 dark:text-slate-300">{{ $diagnostics['php']['version'] }}</td>
                    </tr>
                    <tr>
                        <td class="px-3 py-2.5 font-semibold">SQLite</td>
                        <td class="px-3 py-2.5"><x-ui.status-badge :status="$diagnostics['sqlite']['available'] ? 'active' : 'error'" :label="$diagnostics['sqlite']['available'] ? 'opérationnel' : 'erreur'" /></td>
                        <td class="px-3 py-2.5 font-mono text-slate-600 dark:text-slate-300">
                            v{{ $diagnostics['sqlite']['version'] ?? '—' }} · journal={{ $diagnostics['sqlite']['journal_mode'] ?? '—' }} · FTS5={{ ($diagnostics['sqlite']['fts5'] ?? false) ? 'OK' : 'non' }}
                        </td>
                    </tr>
                    <tr>
                        <td class="px-3 py-2.5 font-semibold">Git</td>
                        <td class="px-3 py-2.5"><x-ui.status-badge :status="$diagnostics['git']['available'] ? 'active' : 'error'" :label="$diagnostics['git']['available'] ? 'disponible' : 'absent'" /></td>
                        <td class="px-3 py-2.5 font-mono text-slate-600 dark:text-slate-300">
                            {{ $diagnostics['git']['available'] ? ($diagnostics['git']['version'].' — '.$diagnostics['git']['path']) : ($diagnostics['git']['error'] ?? 'Introuvable') }}
                        </td>
                    </tr>
                    <tr>
                        <td class="px-3 py-2.5 font-semibold">Node.js</td>
                        <td class="px-3 py-2.5"><x-ui.status-badge :status="$diagnostics['node']['available'] ? 'active' : 'pending'" :label="$diagnostics['node']['available'] ? 'disponible' : 'mode dégradé'" /></td>
                        <td class="px-3 py-2.5 font-mono text-slate-600 dark:text-slate-300">
                            {{ $diagnostics['node']['available'] ? ($diagnostics['node']['version'].' — '.$diagnostics['node']['path']) : 'Absent (Hooks & sync périodique actifs)' }}
                        </td>
                    </tr>
                    <tr>
                        <td class="px-3 py-2.5 font-semibold">Watcher</td>
                        <td class="px-3 py-2.5"><x-ui.status-badge :status="$diagnostics['watcher']['running'] ? 'active' : 'paused'" :label="$diagnostics['watcher']['status']" /></td>
                        <td class="px-3 py-2.5 font-mono text-slate-600 dark:text-slate-300">moteur={{ $diagnostics['watcher']['engine'] }}</td>
                    </tr>
                    <tr>
                        <td class="px-3 py-2.5 font-semibold">MCP</td>
                        <td class="px-3 py-2.5"><x-ui.status-badge :status="$diagnostics['mcp']['enabled'] ? 'active' : 'paused'" :label="$diagnostics['mcp']['enabled'] ? 'activé' : 'désactivé'" /></td>
                        <td class="px-3 py-2.5 font-mono text-slate-600 dark:text-slate-300">STDIO: {{ $diagnostics['mcp']['stdio_handle'] }} · HTTP: {{ $diagnostics['mcp']['http_path'] }}</td>
                    </tr>
                    <tr>
                        <td class="px-3 py-2.5 font-semibold">Base de données</td>
                        <td class="px-3 py-2.5"><x-ui.status-badge :status="$diagnostics['database']['writable'] ? 'active' : 'error'" :label="$diagnostics['database']['writable'] ? 'accessible' : 'erreur'" /></td>
                        <td class="px-3 py-2.5 font-mono text-slate-600 dark:text-slate-300">{{ $diagnostics['database']['path'] }}</td>
                    </tr>
                    <tr>
                        <td class="px-3 py-2.5 font-semibold">Stockage local</td>
                        <td class="px-3 py-2.5"><x-ui.status-badge :status="$diagnostics['storage']['writable'] ? 'active' : 'error'" :label="$diagnostics['storage']['writable'] ? 'accessible' : 'lecture seule'" /></td>
                        <td class="px-3 py-2.5 font-mono text-slate-600 dark:text-slate-300">
                            {{ $diagnostics['storage']['path'] }} @if ($diagnostics['storage']['free_human']) · libre : {{ $diagnostics['storage']['free_human'] }} @endif
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        @if ($showDiagnosticReport)
            <pre class="mt-4 overflow-x-auto rounded-lg border border-slate-200 bg-slate-50 p-3 font-mono text-[11px] text-slate-700 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-300">{{ $diagnosticReportText }}</pre>
        @endif
    </section>

    <!-- Mises à jour silencieuses -->
    <section class="mb-6 rounded-xl border border-slate-200 bg-white p-5 text-xs dark:border-slate-800 dark:bg-slate-900">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Mises à jour de l'application (silencieuses)</h2>
                <p class="mt-0.5 text-slate-500 dark:text-slate-400">
                    Téléchargement automatique en arrière-plan, remplacement silencieux à la fermeture ou redémarrage à la demande sans bloquer votre travail.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" wire:click="checkUpdates" wire:loading.attr="disabled"
                        class="rounded-lg border border-slate-200 px-3 py-1.5 font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">
                    Rechercher une mise à jour
                </button>
                @if ($updateState['status'] === 'ready')
                    <button type="button" wire:click="installAndRestart" wire:loading.attr="disabled"
                            class="rounded-lg bg-emerald-600 px-3 py-1.5 font-medium text-white hover:bg-emerald-700">
                        Redémarrer et installer (v{{ $updateState['version'] }})
                    </button>
                @endif
            </div>
        </div>
        <div class="mt-3 flex flex-wrap items-center gap-4 text-[11px] text-slate-500 dark:text-slate-400">
            <span>État : <strong class="text-slate-800 dark:text-slate-200">{{ $updateState['status'] }}</strong></span>
            <span>Fournisseur : <strong class="font-mono">{{ $diagnostics['nativephp']['updater_provider'] }}</strong></span>
            @if ($updateState['version'])
                <span>Version détectée : <strong class="font-mono">v{{ $updateState['version'] }}</strong></span>
            @endif
            @if ($updateState['error'])
                <span class="text-rose-600 dark:text-rose-400">{{ $updateState['error'] }}</span>
            @endif
        </div>
    </section>

    <div class="grid gap-6 lg:grid-cols-2">
        <!-- Git, Hooks & Watcher -->
        <section class="rounded-xl border border-slate-200 bg-white p-5 text-xs dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-3 text-sm font-semibold">Git, Hooks & Watcher</h2>
            <dl class="space-y-2.5">
                <div class="flex justify-between">
                    <dt class="text-slate-500">Binaire Git</dt>
                    <dd class="font-mono">{{ $gitConfig['binary'] }} (timeout {{ $gitConfig['timeout_seconds'] }}s)</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-slate-500">Profondeur de découverte</dt>
                    <dd>{{ $gitConfig['max_depth'] }} niveaux</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-slate-500">Sync légère / complète</dt>
                    <dd>{{ $gitConfig['light_sync_minutes'] }} min / {{ $gitConfig['full_sync_minutes'] }} min</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-slate-500">Moteur Watcher</dt>
                    <dd class="font-mono">{{ $gitConfig['watcher_engine'] }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-slate-500">Hooks gérés</dt>
                    <dd class="font-mono">{{ implode(', ', $gitConfig['managed_hooks']) }}</dd>
                </div>
            </dl>
        </section>

        <!-- Serveur MCP & Propositions -->
        <section class="rounded-xl border border-slate-200 bg-white p-5 text-xs dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-3 text-sm font-semibold">Serveur MCP & Propositions IA</h2>
            <dl class="space-y-2.5">
                <div class="flex justify-between">
                    <dt class="text-slate-500">Token STDIO configuré</dt>
                    <dd>{{ $mcpConfig['stdio_token_configured'] ? 'Oui (masqué)' : 'Non' }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-slate-500">Capacités STDIO par défaut</dt>
                    <dd class="font-mono">{{ $mcpConfig['stdio_abilities'] }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-slate-500">Agents connus / Dernière connexion</dt>
                    <dd>{{ $agentsCount }} · {{ $lastConnection?->last_seen_at?->diffForHumans() ?? 'jamais' }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-slate-500">Écritures durables MCP via proposition</dt>
                    <dd><x-ui.status-badge :status="$mcpConfig['require_proposals_for_durable_writes'] ? 'active' : 'paused'" :label="$mcpConfig['require_proposals_for_durable_writes'] ? 'strict' : 'standard'" /></dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-slate-500">TTL / Payload max propositions</dt>
                    <dd>{{ $proposalConfig['default_ttl_hours'] }} h · {{ number_format($proposalConfig['max_payload_bytes']) }} o</dd>
                </div>
            </dl>
        </section>
    </div>
</div>
