# Architecture — Lot 01 : Foundation & Git Discovery

## 1. Monolithe modulaire orienté domaine

Le code est découpé en trois couches strictes :

- `app/Domain/` : Modèles Eloquent (`Project`, `Repository`, `Branch`, `Worktree`), leurs relations et leurs Enums (`ProjectStatus`, `BranchStatus`, `BranchPriority`). Aucune dépendance vers Livewire, HTTP, Console ou MCP.
- `app/Application/` : Cas d'usage et services d'orchestration (`ProjectDiscoveryService`, `BranchDiscoveryService`) et leurs rapports immuables (`ProjectDiscoveryReport`, `BranchDiscoveryReport`).
- `app/Infrastructure/` : Frontières externes (`PathNormalizer`, `GitClientInterface`, `NativeGitClient`, DTOs Git, `GitException` et `GitErrorCode`).

## 2. Base de données SQLite locale

- **UUID** (`HasUuids`) pour toutes les clés primaires afin de préparer des échanges stables via API REST et MCP.
- **Mode `WAL` + `busy_timeout = 5000ms`** configurés dans `config/database.php` pour anticiper les accès concurrents entre l'application Web/Desktop, les workers et les processus MCP STDIO.
- **Déduplication Windows/multi-OS** : chaque `Repository` et `Worktree` conserve son chemin original (`path`) ainsi qu'une clé normalisée (`normalized_path`, séparateurs `/` et casse normalisée sous Windows) soumise à une contrainte `UNIQUE`.

## 3. Sécurité et isolation Git (`NativeGitClient`)

- Toute commande Git passe par `GitClientInterface` et `Symfony\Component\Process\Process` avec des **tableaux d'arguments séparés** (aucune concaténation shell).
- Tous les chemins sont validés via `PathNormalizer::resolveExistingDirectory()`, et toutes les références Git (`branch`, `from`, `to`, `remote`) sont vérifiées contre l'injection d'options (préfixe `-`, caractères nuls, espaces).
- Les erreurs sont typées via `GitException` + `GitErrorCode` (`GIT_INVALID_PATH`, `GIT_NOT_A_REPOSITORY`, `GIT_INVALID_REFERENCE`, `GIT_COMMAND_FAILED`, `GIT_COMMAND_TIMEOUT`).

## 4. Gestion des Worktrees et cycle de vie des branches

- Lors de la découverte d'un dossier, `ProjectDiscoveryService` résout le worktree primaire (`git worktree list --porcelain`) pour éviter d'enregistrer un worktree secondaire comme un dépôt séparé.
- Une branche supprimée dans Git est conservée en base avec `deleted_at` renseigné. Si elle est recréée ultérieurement avec le même nom, `BranchDiscoveryService` la réactive (`deleted_at = null`) en préservant sa fiche et son historique.

## 5. Hors périmètre volontaire du Lot 01

- Mémoire versionnée, notes, tâches et sessions (Lot 02+).
- Git Hooks, filesystem watcher et queue workers (Lot 03+).
- API REST, serveur MCP et propositions IA (Lots ultérieurs).
- Interface graphique complète Desktop/Web (starter kit Livewire initialisé comme socle uniquement).
