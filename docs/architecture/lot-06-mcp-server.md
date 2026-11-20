# Architecture — Lot 06 : MCP Server & AI Agent Integration

## 1. Package et architecture

- **Package** : `laravel/mcp ^1.2` (`v1.2.1`, nativement compatible Laravel 13 et PHP 8.4).
- **Serveur unique** : `App\Mcp\Servers\GitMemoryServer` enregistré dans `routes/ai.php` sur les deux transports :
  - **STDIO** : `Mcp::local('git-memory', GitMemoryServer::class)` → lancé par `php artisan mcp:start git-memory`.
  - **Streamable HTTP** : `Mcp::web('/mcp', GitMemoryServer::class)->middleware(['api.local', 'auth:sanctum', 'throttle:api-local'])`.
- **Découplage strict** : tous les Tools et Resources appellent directement les Actions/Services métier existants (Lots 01–04), jamais l'API REST HTTP et jamais SQL directement.

## 2. Identification, autorisations et journalisation des agents

- **Identité logique vs Connexion (`agent_connections`)** :
  - `agent_key` identifie logiquement un agent à travers plusieurs reconnexions STDIO ou requêtes HTTP (`token-<id>` ou `stdio-<slug>`), tandis que `transport` distingue `stdio` et `streamable_http`.
  - Aucun token en clair n'est jamais stocké dans `agent_connections` ou `agent_activity_logs`.
- **Autorisations (`McpToolExecutor`)** :
  - Streamable HTTP : vérifie les capacités Sanctum (`read`, `write`, `sync`) du token Bearer.
  - STDIO : ne dispose pas de `sync` par défaut (`GIT_MEMORY_MCP_STDIO_ABILITIES=read,write`), ou valide un token Sanctum passé dans `GIT_MEMORY_MCP_TOKEN`.
- **Journalisation (`agent_activity_logs`)** :
  - Enregistre `activity_type` (`tool_call` / `resource_read`), `target_name`, `status` (`success` / `failure`), `error_code`, `duration_ms`, `subject_type`, `subject_id`.
  - Ne stocke ni tokens ni contenus complets de notes/mémoires ; résilient (un échec de log ne bloque jamais l'opération métier).
- **Traçabilité** :
  - Toutes les écritures MCP passent `MemorySource::Agent` et `created_by_agent`.
  - `development_sessions` enregistre `initiated_by = 'agent'` et `agent_connection_id` lors d'un `start_session` via MCP.

## 3. Catalogue exposé

- **21 Tools** : `list_projects`, `list_branches`, `prepare_branch_resume`, `get_branch_memory`, `search_memory`, `list_tasks`, `list_git_events`, `list_proposals`, `get_proposal`, `get_proposal_status` (`read`) ; `create_note`, `create_task`, `update_task`, `update_branch_memory`, `start_session`, `pause_session`, `resume_session`, `complete_session`, `update_session_summary`, `create_proposal` (`write`) ; `sync_repository` (`sync`).
  - Note Lot 07 : aucun outil MCP d'approbation, de rejet ou d'application humaine n'est exposé. Lorsque `GIT_MEMORY_MCP_REQUIRE_PROPOSALS=true`, `update_branch_memory` refuse les écritures directes et redirige l'agent vers `create_proposal`.
- **5 Resources (lecture seule)** : `git-memory://projects`, `git-memory://branches/{branch_id}/resume-context`, `git-memory://branches/{branch_id}/memory`, `git-memory://branches/{branch_id}/tasks`, `git-memory://branches/{branch_id}/notes`.
- **4 Prompts** : `resume_development`, `analyze_branch`, `end_development_session`, `document_technical_decision`.

## 4. Limites connues

- L'identité déclarée en mode STDIO sans token (`GIT_MEMORY_MCP_AGENT_NAME`) est informative, non cryptographique ; pour un contrôle strict en STDIO, définir `GIT_MEMORY_MCP_TOKEN` avec un token Sanctum.
- Sous Windows + NativePHP Desktop, le serveur Streamable HTTP `/mcp` est disponible tant que le serveur Laravel local tourne, tandis que STDIO est lancé directement à la demande par le client MCP.
