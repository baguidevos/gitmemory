# Architecture — Lot 04 : Sessions & Development Context

## 1. Choix d'architecture et séparation des concepts

Git Memory maintient une frontière stricte entre trois concepts :

| Concept | Responsabilité | Tables |
| --- | --- | --- |
| **Git Events** | Faits techniques observés dans le dépôt | `git_events`, `commits`, `branch_commits` |
| **Sessions** | Périodes explicites de travail humain sur un worktree | `development_sessions`, `session_intervals` |
| **Branch Memory** | Connaissances durables versionnées sur une branche | `memory_versions`, `tasks`, `notes` |

## 2. Modèle de données et évitement du conflit SQL Laravel

- Laravel 13 crée par défaut une table HTTP `sessions` (`SESSION_DRIVER=database`).
- Pour préserver totalement le fonctionnement Web/Livewire sans collision, les sessions de développement sont stockées dans **`development_sessions`** via le modèle `App\Domain\Sessions\Models\Session` (`protected $table = 'development_sessions';`).
- Les périodes actives sont enregistrées dans **`session_intervals`** (`id` UUID, `session_id` FK, `started_at`, `ended_at` nullable).
- La table **`notes`** reçoit une colonne `session_id` nullable (`nullOnDelete`) et indexée afin de préserver 100 % des notes existantes sans session.

## 3. Statuts et transitions contrôlées (`SessionStatus`)

Transitions autorisées et vérifiées par `SessionStatus::canTransitionTo()` :

- `active` → `paused` (`PauseSession`)
- `paused` → `active` (`ResumeSession`)
- `active` → `completed` (`CompleteSession`)
- `paused` → `completed` (`CompleteSession`)
- `active` → `interrupted` (`SessionRecoveryService`)

Les statuts `completed` et `interrupted` sont **terminaux** : une session terminée ou interrompue reste consultable dans l'historique mais ne peut plus être reprise directement (`SessionErrorCode::InvalidTransition`).

## 4. Règle de concurrence par worktree

- Une seule session `active` par `worktree_id` est autorisée à la fois ; plusieurs sessions `paused`, `completed` ou `interrupted` peuvent coexister dans l'historique.
- Deux worktrees différents d'un même dépôt peuvent avoir chacun leur session `active` simultanément.
- **Double protection** : vérification dans `DB::transaction()` + **index unique partiel SQLite** `development_sessions_one_active_per_worktree ON development_sessions(worktree_id) WHERE status = 'active'`.

## 5. Calcul des durées (`SessionDurationService`)

- Aucune durée n'est dupliquée en base : elles sont calculées à la demande à partir de `started_at`, `ended_at` et `session_intervals`.
- **Durée calendaire** (`calendar_seconds`) : temps écoulé entre `started_at` et `ended_at ?? now`.
- **Durée active** (`active_seconds`) : somme des intervalles `[interval.started_at, interval.ended_at ?? effectiveEnd]`. Les périodes de pause ne créent aucun intervalle ouvert et sont donc exclues automatiquement.
- **Durée en pause** (`paused_seconds`) : `calendar_seconds - active_seconds`.

## 6. Détection prudente des interruptions (`SessionRecoveryService`)

- Une session `paused` n'est **jamais** interrompue automatiquement.
- Une session `active` n'est **jamais** interrompue simplement par absence d'événement Git.
- `SessionRecoveryService::recoverStaleSessions()` inspecte uniquement les sessions `active` dont `last_activity_at <= now - stale_after_minutes` (configurable dans `config/git-memory.php`, 240 min par défaut).
- Lors de la récupération, l'intervalle ouvert et `ended_at` sont figés à `last_activity_at` (sans inventer de durée après la dernière activité connue), le statut passe à `interrupted`, et l'opération est strictement **idempotente**.

## 7. Lien Sessions ↔ Notes et Sessions ↔ Git Events

- **Notes** : `Note::session()` (nullable). `AddBranchNote` et `UpdateBranchNote` acceptent `?Session $session = null` en vérifiant que la session appartient bien à la même branche.
- **Git Events** : aucun `session_id` forcé dans `GitEventCollector` (Lot 03 intact). La corrélation dans `PrepareBranchResume` exploite `(repository_id, branch_id, worktree_id)` et `occurred_at`, évitant toute attribution abusive d'événements reçus en retard.

## 8. Construction du contexte de reprise (`PrepareBranchResume`)

- `PrepareBranchResume` réutilise directement `MemoryContextBuilder` (zéro duplication), complète avec les métadonnées du worktree, les événements Git récents, la dernière session et sa durée calculée par `SessionDurationService`, puis résout `next_action` de manière explicite (session la plus récente → sinon mémoire de branche → sinon `null`).
- Produit le DTO typé `BranchResumeContext` (`schema_version = 1`, `JsonSerializable`), prêt pour la future API REST et le serveur MCP.

## 9. Commandes Artisan ajoutées

- `php artisan git-memory:sessions:recover {--stale-minutes=} {--dry-run}` : récupération prudente et idempotente des sessions abandonnées.
- `php artisan git-memory:branch:resume {branch} {--worktree=} {--json}` : génération du contexte de reprise structuré.

## 10. Limites connues du Lot 04

- L'index unique partiel `WHERE status = 'active'` est appliqué pour SQLite (et compatible PostgreSQL) ; un futur support MySQL nécessiterait une colonne générée dédiée.
- Les propositions de résumés générés par des agents IA (`ai_proposals`) et l'exposition MCP/REST restent volontairement dans les lots suivants.
