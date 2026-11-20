<div>
    <x-ui.page-header title="Paramètres" subtitle="Configuration active de Git Memory (lecture seule sur la source de vérité config/git-memory.php)." />

    <div class="grid gap-6 lg:grid-cols-2">
        <!-- Général & Apparence -->
        <section class="rounded-xl border border-slate-200 bg-white p-5 text-xs dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-3 text-sm font-semibold">Général & Apparence</h2>
            <dl class="space-y-2.5">
                <div class="flex justify-between">
                    <dt class="text-slate-500">Application</dt>
                    <dd class="font-semibold">{{ $appName }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-slate-500">Mode de stockage</dt>
                    <dd class="font-mono">SQLite (local-first, WAL + FTS5)</dd>
                </div>
                <div class="flex items-center justify-between pt-2">
                    <dt class="text-slate-500">Thème d'interface</dt>
                    <dd class="text-slate-600 dark:text-slate-300">Sélecteur clair/sombre persisté dans le navigateur</dd>
                </div>
            </dl>
        </section>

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

        <!-- Serveur MCP -->
        <section class="rounded-xl border border-slate-200 bg-white p-5 text-xs dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-3 text-sm font-semibold">Serveur MCP</h2>
            <dl class="space-y-2.5">
                <div class="flex justify-between">
                    <dt class="text-slate-500">Statut</dt>
                    <dd><x-ui.status-badge :status="$mcpConfig['enabled'] ? 'active' : 'paused'" :label="$mcpConfig['enabled'] ? 'activé' : 'désactivé'" /></dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-slate-500">Endpoint Streamable HTTP</dt>
                    <dd class="font-mono">{{ $mcpConfig['http_path'] }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-slate-500">Handle STDIO</dt>
                    <dd class="font-mono">{{ $mcpConfig['stdio_handle'] }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-slate-500">Capacités STDIO par défaut</dt>
                    <dd class="font-mono">{{ $mcpConfig['stdio_abilities'] }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-slate-500">Token STDIO configuré</dt>
                    <dd>{{ $mcpConfig['stdio_token_configured'] ? 'Oui (masqué)' : 'Non' }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-slate-500">Agents connus / Dernière connexion</dt>
                    <dd>{{ $agentsCount }} · {{ $lastConnection?->last_seen_at?->diffForHumans() ?? 'jamais' }}</dd>
                </div>
            </dl>
        </section>

        <!-- Propositions IA -->
        <section class="rounded-xl border border-slate-200 bg-white p-5 text-xs dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-3 text-sm font-semibold">Propositions IA & Validation humaine</h2>
            <dl class="space-y-2.5">
                <div class="flex justify-between">
                    <dt class="text-slate-500">Exiger une proposition pour les écritures durables MCP</dt>
                    <dd><x-ui.status-badge :status="$mcpConfig['require_proposals_for_durable_writes'] ? 'active' : 'paused'" :label="$mcpConfig['require_proposals_for_durable_writes'] ? 'strict' : 'standard'" /></dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-slate-500">Durée de validité par défaut (TTL)</dt>
                    <dd>{{ $proposalConfig['default_ttl_hours'] }} heures</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-slate-500">Taille maximale de payload</dt>
                    <dd>{{ number_format($proposalConfig['max_payload_bytes']) }} octets</dd>
                </div>
            </dl>
        </section>
    </div>
</div>
