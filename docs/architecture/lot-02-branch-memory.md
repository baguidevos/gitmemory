# Architecture — Lot 02 : Branch Memory & Technical History

## 1. Nouveaux modèles et relations

Cinq entités complètent le noyau du Lot 01 :

- **`Commit`** (`commits`) : commit Git identifié par `UNIQUE(repository_id, hash)` (UUID, `short_hash`, `message`, auteur, `committed_at`). Relation `belongsTo(Repository)` et `belongsToMany(Branch)` via `BranchCommit`.
- **`BranchCommit`** (`branch_commits`) : table pivot UUID avec `UNIQUE(branch_id, commit_id)` et `observed_at`, permettant d'associer un même commit à plusieurs branches sans doublon.
- **`MemoryVersion`** (`memory_versions`) : historique immuable (append-only, sans `updated_at`) avec `UNIQUE(branch_id, version)`, `content` JSON structuré, `source` (`MemorySource`), `change_reason` et `created_by_agent`.
- **`Task`** (`tasks`) : tâches par branche avec `TaskStatus` (`pending`, `in_progress`, `completed`, `cancelled`), `TaskPriority`, `MemorySource`, `position` et `completed_at`.
- **`Note`** (`notes`) : notes typées avec `NoteType` (`observation`, `technical_decision`, `problem`, `solution`, `reminder`, `general`) et `MemorySource`. *(La colonne `session_id` sera ajoutée par migration dédiée lors du Lot Sessions.)*

Relations ajoutées :
- `Repository::commits()` (`HasMany`)
- `Branch::commits()` (`BelongsToMany` via `BranchCommit`), `Branch::memoryVersions()` (`HasMany` trié par version décroissante), `Branch::latestMemoryVersion()` (`HasOne::ofMany('version', 'max')`), `Branch::tasks()` (`HasMany`), `Branch::notes()` (`HasMany`).

## 2. Format de mémoire versionné (`BranchMemoryContent`)

Chaque entrée `memory_versions.content` est validée et normalisée par le Value Object immuable `App\Domain\Memory\ValueObjects\BranchMemoryContent` :

```json
{
  "schema_version": 1,
  "objective": "Gérer les paiements partiels",
  "description": "Ajout des versements échelonnés et calcul du solde.",
  "status": "in_progress",
  "current_state": "Modèle créé, validation des montants en cours.",
  "completed_work": ["Création du modèle Payment"],
  "technical_decisions": ["Stocker les montants en centimes"],
  "known_issues": ["Arrondi TVA à vérifier"],
  "remaining_work": ["Tests de solde restant"],
  "next_action": "Implémenter la validation du montant versé"
}
```

- `schema_version` (actuellement `1`) permet d'introduire ultérieurement des migrations de format en lecture sans casser les anciennes versions stockées.
- Toute écriture passe par `BranchMemoryContent::fromArray()` qui rejette les contenus vides ou mal typés (`MemoryErrorCode::InvalidContent`).

## 3. Versionnement et cohérence transactionnelle

- `MemoryVersionService` incrémente les versions de manière strictement monotone (`1, 2, 3...`).
- Un paramètre optionnel `expectedVersion` permet le contrôle de concurrence optimiste ; la contrainte SQLite `UNIQUE(branch_id, version)` sert de filet de sécurité final (`MemoryErrorCode::VersionConflict`).
- **Restauration non destructive** : `RestoreMemoryVersion` lit le contenu de la version cible et crée une **nouvelle version** (ex. v4 restaurée depuis v1), sans jamais supprimer les versions intermédiaires.
- Chaque création/modification/restauration s'exécute dans `DB::transaction()` : validation → écriture `memory_versions` → synchronisation des champs résumés sur `branches` (`purpose`, `description`, `status`) → mise à jour de l'index FTS5.

## 4. Services et Actions métier

### Services (`app/Application/`)
- `BranchMemoryService` : lecture de la mémoire courante (`BranchMemorySnapshot`), création initiale, mise à jour et restauration.
- `MemoryVersionService` : gestion des versions, lecture de l'historique et détection des conflits.
- `MemoryContextBuilder` : construit un `BranchContext` structuré, borné et sérialisable en JSON (projet, dépôt, branche, mémoire courante, tâches actives, notes récentes, décisions techniques consolidées, commits récents, dernière activité) avec filtres d'inclusion (`includeTasks`, `includeNotes`, `includeRecentCommits`) et limites configurables.
- `MemorySearchService` : recherche plein texte, indexation unitaire et reconstruction complète (`rebuildIndex()`).
- `CommitSynchronizationService` : persistance idempotente des commits par branche ou par dépôt sans jamais altérer Git ni la mémoire métier.

### Actions (`app/Application/Memory/Actions/`)
`CreateBranchMemory`, `UpdateBranchMemory`, `RestoreMemoryVersion`, `AddBranchNote`, `UpdateBranchNote`, `DeleteBranchNote`, `CreateBranchTask`, `UpdateBranchTask`, `CompleteBranchTask`, `ReopenBranchTask`, `DeleteBranchTask`.

## 5. Recherche locale SQLite FTS5

- Table virtuelle : `memory_search_index` créée via migration avec `tokenize='unicode61 remove_diacritics 2'` (recherche insensible aux accents).
- Colonnes `UNINDEXED` : `entity_type`, `entity_id`, `branch_id`, `repository_id` (stockées pour le filtrage et la suppression ciblée sans polluer les tokens plein texte).
- Colonnes indexées : `title`, `body`.
- Isolation derrière `MemorySearchIndexInterface` → `Fts5MemorySearchIndex`.
- Les requêtes utilisateur sont découpées et protégées par guillemets + wildcard préfixe (`"terme"*`) afin d'éviter toute erreur de syntaxe FTS5 sur des caractères spéciaux (`/`, `-`, `:`).
- Les branches marquées `deleted_at IS NOT NULL` sont exclues par défaut (`includeDeletedBranches: false`).
- `MemorySearchService::rebuildIndex()` vide et reconstruit intégralement l'index dans une transaction.

## 6. Synchronisation Git (commits et branches distantes)

- `NativeGitClient::getBranches(path, includeRemote: true)` lit également `refs/remotes` sans jamais exécuter `git fetch` et ignore les pointeurs symboliques `*/HEAD`.
- `CommitSynchronizationService` utilise le hash SHA complet comme clé logique unique dans le dépôt, associe un même commit à toutes les branches qui le contiennent via `branch_commits`, et reste strictement découplé de la mémoire documentée.

## 7. Limites connues du Lot 02

- La colonne `notes.session_id` sera ajoutée dans le lot Sessions.
- `BranchDiscoveryService` ne déclenche pas automatiquement la synchronisation des commits afin de garder les deux opérations découplées et rapides.
- Les requêtes FTS5 reposent sur le driver `sqlite` ; un futur support PostgreSQL nécessitera une implémentation dédiée de `MemorySearchIndexInterface`.
