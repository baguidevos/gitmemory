# Architecture — Lot 03 : Git Events & Automatic Synchronization

## 1. Architecture de collecte et sources d'événements

Git Memory combine trois mécanismes complémentaires, le dépôt Git restant toujours la source de vérité :

1. **Git Hooks relais** (`GitHookEventSource`) : notification immédiate après `post-checkout`, `post-commit`, `post-merge` et `post-rewrite`.
2. **Filesystem Watcher** (`FilesystemEventSource` + `NodeFsRepositoryWatcher`) : détection OS-native des changements dans `.git` (`HEAD`, `packed-refs`, `refs/heads`, `refs/remotes`, `worktrees`).
3. **Synchronisation périodique** (`routes/console.php` + `git-memory:sync`) : réconciliation légère et complète pour rattraper tout événement manqué.

Toutes les sources alimentent un point d'entrée unique : `GitEventCollector::collect(IncomingGitEvent)`.

## 2. Modèle `GitEvent` et idempotence

- Table `git_events` (UUID, `repository_id`, `worktree_id` nullable, `branch_id` nullable, `event_type`, `event_key` **UNIQUE**, `payload` JSON, `occurred_at`, `processed_at` nullable, `created_at`).
- Enum `GitEventType` : `repository_discovered`, `branch_created`, `branch_switched`, `branch_deleted`, `commit_created`, `branch_merged`, `history_rewritten`, `worktree_created`, `worktree_removed`, `repository_changed`, `repository_unavailable`.
- **Idempotence** : `event_key` (explicite ou empreinte SHA-256 déterministe) empêche tout doublon au niveau applicatif et SQLite. Un événement déjà présent retourne `wasDuplicate = true` sans redéclencher `ProcessGitEventJob`.
- **Rétention** : `CleanupOldGitEventsJob` purge uniquement les événements **déjà traités** (`processed_at IS NOT NULL`) au-delà de `git-memory.events.retention_days` (30 jours par défaut).

## 3. Git Hooks relais non destructifs

- `GitHookInstaller` résout le dossier réel des hooks via `git rev-parse --path-format=absolute --git-path hooks`, ce qui prend nativement en charge les **worktrees** et `core.hooksPath`.
- Si un hook utilisateur existe déjà (sans marqueur `# GIT-MEMORY-MANAGED-HOOK`), il est déplacé vers `<hook>.git-memory-orig` et exécuté **en premier** par le script relais (avec conservation de ses arguments `"$@"` et de son code de sortie).
- Le relais appelle ensuite `php artisan git-memory:hook-ingest` en ignorant les erreurs (`|| true`) afin de ne jamais bloquer une commande Git.
- `git-memory:hooks-remove` supprime uniquement les hooks marqués `# GIT-MEMORY-MANAGED-HOOK` et restaure `<hook>.git-memory-orig` à son emplacement d'origine.

## 4. Filesystem Watcher (`NodeFsRepositoryWatcher`)

- **Moteur retenu** : script ESM Node.js zéro-dépendance (`resources/watcher/git-fs-watcher.mjs`) reposant sur `fs.watch` natif de l'OS (`ReadDirectoryChangesW` sous Windows, `FSEvents` sous macOS, `inotify` sous Linux).
- **Justification** : Node.js est déjà présent dans la chaîne Laravel/Vite (aucune dépendance binaire externe comme `watchexec` à installer), fonctionne nativement sous Windows sans polling agressif, et reste entièrement interchangeable via `RepositoryWatcherInterface`.
- **Chemins surveillés** : `HEAD`, `packed-refs`, `refs/heads/*`, `refs/remotes/*`, `worktrees/*` dans le répertoire Git commun résolu par `git rev-parse --git-common-dir` (fichiers `.lock`, `objects/` et `logs/` ignorés).
- **Résilience** : `WatcherManager` gère l'enregistrement via `RepositoryWatchRegistry`, ignore les dépôts indisponibles et relance le processus enfant en cas d'erreur.

## 5. Synchronisation complète, incrémentale et événements métier

- `RepositorySyncService` protège chaque dépôt par un verrou `Cache::lock('git-memory:sync:'.$repository->id)` (compatible driver `database`/`array`, sans Redis).
- **Séparation stricte** :
  - `GitEventReceived` = événement technique brut reçu d'une source.
  - `BranchCreated`, `BranchSwitched`, `BranchDeleted`, `BranchMerged`, `CommitDetected`, `WorktreeCreated`, `WorktreeRemoved`, `RepositoryUnavailable` = événements métier émis **uniquement après inspection Git** confirmant le changement réel.
- **Incrémental vs Complet** :
  - `branch_switched`, `branch_created`, `branch_deleted`, `worktree_*` → synchronisation ciblée branches + worktrees.
  - `commit_created` → synchronisation ciblée de la branche concernée.
  - `repository_changed`, `branch_merged`, `history_rewritten` ou événements ambigus → réconciliation complète (`syncFull`).

## 6. Jobs Laravel, Scheduler et gestion des processus Windows

- Jobs (`app/Jobs/`) : `ProcessGitEventJob`, `SyncRepositoryJob`, `ScanRepositoryBranchesJob`, `SyncRepositoryCommitsJob`, `SyncRepositoryWorktreesJob`, `CleanupOldGitEventsJob`, tous idempotents et protégés par `WithoutOverlapping`.
- Scheduler (`routes/console.php`) : synchronisation légère toutes les 5 min, complète toutes les heures, purge quotidienne (intervalles configurables dans `config/git-memory.php`).
- `ProcessLifecycleService` gère les fichiers PID sous `storage/app/git-memory/pids/`, détecte les doublons, nettoie les processus orphelins et privilégie toujours un arrêt gracieux (`taskkill /PID <pid> /T` sous Windows ou `SIGTERM` sous Unix avec attente de terminaison) avant un arrêt forcé en dernier recours (`/F` ou `SIGKILL`).

## 7. Particularités Windows & limites connues

- L'extension PHP `pcntl` n'est pas disponible sous Windows : `git-memory:watch` s'arrête proprement via Ctrl+C (bloc `finally`) ou via `ProcessLifecycleService::stopService('watcher')`.
- Les hooks Git sous Windows s'exécutent via le `/bin/sh` embarqué par Git for Windows ; les chemins PHP/Artisan/dépôt sont convertis en séparateurs `/` et échappés en guillemets simples POSIX.
- Si Node.js n'est pas installé sur une machine cible, l'application reste pleinement opérationnelle via les Git Hooks et la synchronisation périodique (`git-memory:health` signale simplement `Watcher Engine: WARN`).
