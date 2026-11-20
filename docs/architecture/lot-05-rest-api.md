# Architecture — Lot 05 : REST API v1 & Application Access Layer

## 1. Principes d'architecture

L'API REST `/api/v1` est une **couche d'exposition HTTP/JSON mince** :

- Les contrôleurs (`app/Http/Api/V1/Controllers/`) ne contiennent aucune logique métier : ils délèguent aux Actions et Services créés dans les Lots 01 à 04.
- Toutes les entrées d'écriture passent par des Form Requests strictes héritant de `StrictApiFormRequest` (validation des règles + rejet explicite des champs inconnus ou non autorisés).
- Toutes les réponses Eloquent passent par des API Resources (`app/Http/Api/V1/Resources/`), avec chargement explicite (`with` / `withCount`) pour éviter les requêtes N+1 et dates normalisées en ISO 8601.
- Livewire et le futur serveur MCP (Lot 06) appellent directement les mêmes Actions métier sans dépendre du protocole HTTP.

## 2. Authentification, capacités et sécurité locale

- **Authentification** : Laravel Sanctum (`personal_access_tokens`), tokens hashés SHA-256 en base, aucune inscription publique ni écran de login.
- **Création / révocation par CLI uniquement** :
  ```powershell
  php artisan git-memory:token:create local-client --abilities=read,write,sync
  php artisan git-memory:token:revoke <token_id>
  ```
- **Capacités (`abilities`)** :
  - `read` : tous les endpoints `GET`.
  - `write` : mémoire de branche, tâches, notes, sessions.
  - `sync` : `POST /api/v1/repositories/{repository}/sync`.
- **Protection réseau locale** :
  - Middleware `EnsureLocalApiHost` (`api.local`) : refuse par défaut toute requête non-loopback (`403 API_REMOTE_ACCESS_DISABLED`). L'exposition distante nécessite `GIT_MEMORY_API_ALLOW_REMOTE=true` explicitement.
  - Rate limiter `throttle:api-local` (120 requêtes/minute par défaut, configurable via `GIT_MEMORY_API_RATE_LIMIT`).
  - Contrainte `whereUuid(...)` sur tous les identifiants UUID dans `routes/api.php`.

## 3. Gestion centralisée des erreurs (`bootstrap/app.php`)

Toutes les erreurs API retournent un JSON structuré `{ "message": "...", "error_code": "..." }` (ou `{ "message": "...", "errors": {...} }` pour la validation Laravel) :

| Exception / Cas | Code HTTP | Exemple `error_code` |
| --- | ---: | --- |
| Token absent / invalide / révoqué | 401 | *(Unauthenticated)* |
| Capacité manquante ou IP distante bloquée | 403 | `API_FORBIDDEN_ABILITY`, `API_REMOTE_ACCESS_DISABLED` |
| Ressource / mémoire / version introuvable | 404 | `MEMORY_NOT_FOUND`, `MEMORY_VERSION_NOT_FOUND` |
| Conflit de version mémoire, transition de session invalide, session active existante | 409 | `MEMORY_VERSION_CONFLICT`, `SESSION_INVALID_TRANSITION`, `SESSION_ACTIVE_ALREADY_EXISTS` |
| Validation / champ non autorisé / payload métier invalide | 422 | `MEMORY_INVALID_CONTENT`, `SESSION_INVALID_WORKTREE`, `GIT_INVALID_PATH` |
| Échec ou timeout Git CLI | 503 | `GIT_COMMAND_FAILED`, `GIT_COMMAND_TIMEOUT` |

## 4. Pagination et filtres

- Toutes les collections acceptent `per_page` (`1` à `100`, défaut `15`), validé par `ResolvesPagination`.
- Filtres disponibles :
  - `/api/v1/branches` : `repository_id`, `status`, `include_deleted`
  - `/api/v1/branches/{branch}/tasks` : `status`, `priority`, `search`
  - `/api/v1/branches/{branch}/notes` : `type`, `session_id`
  - `/api/v1/sessions` : `worktree_id`, `branch_id`, `status`
  - `/api/v1/git-events` : `repository_id`, `worktree_id`, `branch_id`, `event_type`, `processed`, `from`, `to`
  - `/api/v1/search` : `q` (obligatoire), `entity_type`, `branch_id`, `repository_id`, `include_deleted`, `limit`

## 5. Spécification OpenAPI

La spécification OpenAPI 3.1 complète est versionnée dans `docs/api/openapi-v1.yaml` (sans dépendance tierce supplémentaire).

## 6. Exemples d'appels HTTP (`curl`)

```bash
# Lister les projets
curl -s http://127.0.0.1:8000/api/v1/projects \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <TOKEN>"

# Mettre à jour la mémoire d'une branche (contrôle optimiste)
curl -s -X PUT http://127.0.0.1:8000/api/v1/branches/<BRANCH_UUID>/memory \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer <TOKEN>" \
  -d '{
    "objective": "Gérer les paiements partiels",
    "status": "in_progress",
    "next_action": "Ajouter les tests de validation",
    "expected_version": 1
  }'

# Préparer le contexte de reprise d'une branche
curl -s http://127.0.0.1:8000/api/v1/branches/<BRANCH_UUID>/resume-context \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <TOKEN>"
```

## 7. Préparation du Lot 06 (Serveur MCP)

- Les contrats JSON et codes d'erreur métier sont stables et prévisibles.
- Le serveur MCP (`laravel/mcp`) appellera directement les Actions métier (`PrepareBranchResume`, `CreateBranchMemory`, `UpdateBranchMemory`, `AddBranchNote`, `CreateBranchTask`, `CompleteBranchTask`, `StartSession`, `CompleteSession`, `MemorySearchService`) sans passer par HTTP, tout en partageant exactement les mêmes règles métier que l'API REST v1.
