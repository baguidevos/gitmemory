# Git Memory — Plan d'implémentation technique

Architecture validée

Laravel + NativePHP

MCP + REST API

Nous allons maintenant passer de la conception à une véritable feuille de route de développement.

Je vais partir sur une architecture Laravel modulaire, avec un principe important : Git Memory doit fonctionner indépendamment de son interface Desktop, de son interface Web et des agents IA.

Cela signifie que le moteur métier doit pouvoir continuer à fonctionner même si :

- NativePHP est fermé ;
- aucun agent IA n'est connecté ;
- le réseau Internet est indisponible ;
- tu travailles directement depuis le terminal ;
- tu utilises un autre éditeur de code.

Je retiens définitivement les décisions suivantes :

| Décision         | Choix                                       |
| ---------------- | ------------------------------------------- |
| Backend          | Laravel                                     |
| Desktop          | NativePHP Desktop                           |
| Interface        | Livewire + Filament ou Blade                |
| Interface Web    | Serveur local Laravel                       |
| Base de données  | SQLite                                      |
| API              | REST API versionnée                         |
| Protocole agents | MCP                                         |
| Transport MCP    | STDIO + Streamable HTTP                     |
| Surveillance Git | Hooks + filesystem watcher + réconciliation |
| Recherche        | SQLite FTS5                                 |
| Tests            | Pest                                        |
| Architecture     | Modulaire, orientée domaine                 |

Je propose de développer le projet en 12 étapes, dans un ordre qui évite de construire prématurément les fonctionnalités IA.

# 1. Architecture définitive du système

Il faut distinguer quatre processus ou responsabilités.


flowchart TB
    subgraph UI["Interfaces"]
      DESK["NativePHP Desktop"]
      WEB["Interface Web locale"]
    end

    subgraph CORE["Git Memory Core - Laravel"]
      API["REST API"]
      APP["Application Services"]
      DOMAIN["Domain Modules"]
      DB[("SQLite")]
    end

    subgraph LOCAL["Services locaux"]
      WATCH["Git Watcher"]
      HOOK["Git Hooks"]
      COLLECTOR["Event Collector"]
      MCP["MCP Server"]
    end

    subgraph EXTERNAL["Clients externes"]
      CODEX["Codex"]
      CLAUDE["Claude Code"]
      CURSOR["Cursor / autres agents"]
      TERMINAL["Terminal / VS Code"]
    end

    DESK --> API
    WEB --> API
    API --> APP
    APP --> DOMAIN
    DOMAIN --> DB

    HOOK --> COLLECTOR
    WATCH --> COLLECTOR
    COLLECTOR --> APP

    MCP --> APP
    CODEX <-->|MCP| MCP
    CLAUDE <-->|MCP| MCP
    CURSOR <-->|MCP| MCP
    TERMINAL --> HOOK


### Une décision que je recommande fortement

Ne fais pas de Git Memory un ensemble de commandes Git directement exposées aux agents.

Le MCP doit appeler les services applicatifs Laravel.

Par exemple :

```
Agent Codex
    |
    | MCP: update_branch_context
    v
MCP Tool
    |
    v
UpdateBranchContext Action
    |
    v
BranchMemoryService
    |
    v
SQLite
```

De cette manière, une modification effectuée par Codex, Claude Code ou l'interface Desktop passe par les mêmes règles métier.

# 2. Organisation du projet Laravel

Je recommande de créer un monolithe modulaire plutôt que plusieurs applications ou microservices.

Pour ton cas, c'est plus simple à développer, à déboguer et à distribuer.

Voici la structure cible :

```
git-memory/
│
├── app/
│   ├── Domain/
│   │   ├── Projects/
│   │   ├── Repositories/
│   │   ├── Branches/
│   │   ├── Commits/
│   │   ├── Memory/
│   │   ├── Sessions/
│   │   ├── Tasks/
│   │   ├── Notes/
│   │   └── Proposals/
│   │
│   ├── Application/
│   │   ├── Projects/
│   │   ├── Branches/
│   │   ├── Memory/
│   │   ├── Sessions/
│   │   └── Synchronization/
│   │
│   ├── Infrastructure/
│   │   ├── Git/
│   │   ├── Filesystem/
│   │   ├── Watcher/
│   │   ├── MCP/
│   │   └── Search/
│   │
│   ├── Http/
│   │   ├── Controllers/Api/V1/
│   │   ├── Requests/Api/V1/
│   │   └── Resources/Api/V1/
│   │
│   ├── Console/
│   │   └── Commands/
│   │
│   └── Providers/
│
├── database/
│   ├── migrations/
│   └── seeders/
│
├── routes/
│   ├── api.php
│   ├── web.php
│   └── console.php
│
├── resources/
│   └── views/
│
├── tests/
│   ├── Feature/
│   ├── Unit/
│   └── Integration/
│
└── config/
    ├── git-memory.php
    └── mcp.php
```

Cette structure est une cible d'organisation, pas une obligation de créer tous les dossiers immédiatement.

Règle d'architecture : les Domain ne doivent pas dépendre de Livewire, Filament, HTTP ou du transport MCP.

# 3. Les migrations : construire la base de données

Je recommande de créer les migrations dans cet ordre pour respecter les dépendances entre les tables.

## 3.1. Liste des migrations

| Ordre | Table               | Responsabilité                 |
| ----- | ------------------- | ------------------------------ |
| 01    | `projects`          | Projets suivis                 |
| 02    | `repositories`      | Dépôts Git                     |
| 03    | `worktrees`         | Espaces de travail Git         |
| 04    | `branches`          | Branches suivies               |
| 05    | `commits`           | Historique des commits         |
| 06    | `branch_commits`    | Association branches / commits |
| 07    | `memory_versions`   | Versions de mémoire            |
| 08    | `sessions`          | Sessions de développement      |
| 09    | `tasks`             | Tâches des branches            |
| 10    | `notes`             | Notes et décisions             |
| 11    | `git_events`        | Événements détectés            |
| 12    | `ai_proposals`      | Propositions de l'IA           |
| 13    | `agent_connections` | Connexions des agents MCP      |

Je rajouterais également `agent_activity_logs` pour tracer les actions réalisées par les agents. Cette table est importante pour l'audit, mais peut être créée lors de la phase MCP.

## 3.2. Détail des tables

### A. `projects`

```
id                  UUID
name                VARCHAR
slug                VARCHAR UNIQUE
description         TEXT NULL
status              VARCHAR DEFAULT active
color               VARCHAR NULL
created_at          TIMESTAMP
updated_at          TIMESTAMP
```

### B. `repositories`

```
id                  UUID
project_id          UUID FK
name                VARCHAR
path                TEXT
git_directory       TEXT NULL
default_branch      VARCHAR NULL
remote_url          TEXT NULL
last_scanned_at     TIMESTAMP NULL
is_available        BOOLEAN DEFAULT true
created_at          TIMESTAMP
updated_at          TIMESTAMP
```

Contraintes :

- Un chemin de dépôt ne doit pas être enregistré deux fois.
- Un projet peut posséder plusieurs dépôts.
- Le chemin doit être normalisé pour éviter les doublons dus aux différences de casse ou de séparateurs sous Windows.

### C. `worktrees`

Cette table est particulièrement importante.

Git permet de travailler sur plusieurs branches simultanément grâce aux worktrees.

```
id                  UUID
repository_id       UUID FK
path                TEXT
branch_id           UUID NULL FK
head_commit         VARCHAR NULL
is_primary          BOOLEAN DEFAULT false
last_scanned_at     TIMESTAMP NULL
created_at          TIMESTAMP
updated_at          TIMESTAMP
```

Ainsi, si tu travailles simultanément sur deux branches d'un même dépôt avec deux worktrees, Git Memory ne confondra pas leurs activités.

### D. `branches`

```
id                  UUID
repository_id       UUID FK
name                VARCHAR
purpose             TEXT NULL
description         TEXT NULL
status              VARCHAR DEFAULT detected
priority            VARCHAR NULL
first_seen_at       TIMESTAMP
last_seen_at        TIMESTAMP
last_activity_at    TIMESTAMP NULL
head_commit         VARCHAR NULL
base_branch         VARCHAR NULL
is_remote           BOOLEAN DEFAULT false
is_merged           BOOLEAN DEFAULT false
merged_at           TIMESTAMP NULL
deleted_at          TIMESTAMP NULL
created_at          TIMESTAMP
updated_at          TIMESTAMP
```

Index recommandé :

```
UNIQUE(repository_id, name)
INDEX(repository_id, status)
INDEX(last_activity_at)
```

Je conserverais les branches supprimées dans la base avec `deleted_at`. Si une branche du même nom est recréée, on peut réactiver sa fiche ou créer un nouvel épisode de suivi. Pour le MVP, je privilégierais la réactivation avec historique conservé.

### E. `commits`

```
id                  UUID
repository_id       UUID FK
hash                VARCHAR(64)
short_hash          VARCHAR(12)
message             TEXT
author_name         VARCHAR NULL
author_email        VARCHAR NULL
committed_at        TIMESTAMP
created_at          TIMESTAMP
```

Contrainte :

```
UNIQUE(repository_id, hash)
```

Ne stocke pas systématiquement le contenu complet des commits ou des fichiers modifiés. Le hash permet de retrouver les données dans Git.

### F. `branch_commits`

```
id                  UUID
branch_id           UUID FK
commit_id           UUID FK
observed_at         TIMESTAMP
```

Cette table permet d'associer un même commit à plusieurs branches.

### G. `memory_versions`

C'est l'une des tables les plus importantes.

```
id                  UUID
branch_id           UUID FK
version             INTEGER
content             TEXT
source              VARCHAR
change_reason       TEXT NULL
created_by_agent    VARCHAR NULL
created_at          TIMESTAMP
```

Valeurs possibles de `source` :

- `manual`
- `ai`
- `agent`
- `system`
- `git_analysis`

Je recommande de stocker le résumé sous forme JSON structurée, tout en gardant un format de lecture Markdown.

### H. `sessions`

```
id                  UUID
branch_id           UUID FK
worktree_id         UUID NULL FK
started_at          TIMESTAMP
ended_at            TIMESTAMP NULL
status              VARCHAR
summary             TEXT NULL
next_action         TEXT NULL
created_at          TIMESTAMP
updated_at          TIMESTAMP
```

Statuts : `active`, `paused`, `completed`.

### I. `tasks`

```
id                  UUID
branch_id           UUID FK
title               VARCHAR
description         TEXT NULL
status              VARCHAR DEFAULT pending
priority            VARCHAR NULL
source              VARCHAR
position            INTEGER DEFAULT 0
completed_at        TIMESTAMP NULL
created_at          TIMESTAMP
updated_at          TIMESTAMP
```

### J. `notes`

```
id                  UUID
branch_id           UUID FK
session_id          UUID NULL FK
title               VARCHAR NULL
content             TEXT
type                VARCHAR
source              VARCHAR
created_at          TIMESTAMP
updated_at          TIMESTAMP
```

Types de notes :

- `observation`
- `technical_decision`
- `problem`
- `solution`
- `reminder`
- `general`

### K. `git_events`

```
id                  UUID
repository_id       UUID FK
worktree_id         UUID NULL FK
branch_id           UUID NULL FK
event_type          VARCHAR
event_key           VARCHAR UNIQUE
payload             JSON
occurred_at         TIMESTAMP
processed_at        TIMESTAMP NULL
created_at          TIMESTAMP
```

Types d'événements :

```
branch_created
branch_switched
branch_deleted
commit_created
merge_detected
worktree_created
worktree_removed
repository_changed
```

`event_key` permet d'éviter le traitement plusieurs fois du même événement.

### L. `ai_proposals`

```
id                  UUID
branch_id           UUID FK
agent_connection_id UUID NULL
proposal_type       VARCHAR
proposed_content    JSON
reason              TEXT NULL
status              VARCHAR DEFAULT pending
reviewed_at         TIMESTAMP NULL
reviewed_by         VARCHAR NULL
created_at          TIMESTAMP
updated_at          TIMESTAMP
```

Types de propositions :

```
initial_description
memory_update
task_creation
task_completion
session_summary
technical_decision
```

### M. `agent_connections`

```
id                  UUID
name                VARCHAR
client_type         VARCHAR
transport           VARCHAR
status              VARCHAR
last_seen_at        TIMESTAMP NULL
created_at          TIMESTAMP
updated_at          TIMESTAMP
```

Ne stocke pas ici les clés privées ou secrets des agents. Les jetons d'authentification doivent être conservés dans un stockage sécurisé adapté.

## 3.3. Identifiants : UUID ou ULID ?

Je choisirais les UUID pour le MVP.

Tu pourrais utiliser :

```
$table->uuid('id')->primary();
```

Et dans tes modèles :

```
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Project extends Model
{
    use HasUuids;
}
```

Cela facilitera les échanges entre API et MCP sans exposer des identifiants séquentiels.

# 4. Les modèles Eloquent et leurs relations

Voici les modèles à créer :

```
Project
Repository
Worktree
Branch
Commit
MemoryVersion
Session
Task
Note
GitEvent
AiProposal
AgentConnection
AgentActivityLog
```

Quelques relations essentielles :

```
// Project.php

public function repositories()
{
    return $this->hasMany(Repository::class);
}

public function branches()
{
    return $this->hasManyThrough(
        Branch::class,
        Repository::class
    );
}
```

```
// Repository.php

public function project()
{
    return $this->belongsTo(Project::class);
}

public function branches()
{
    return $this->hasMany(Branch::class);
}

public function worktrees()
{
    return $this->hasMany(Worktree::class);
}
```

```
// Branch.php

public function repository()
{
    return $this->belongsTo(Repository::class);
}

public function tasks()
{
    return $this->hasMany(Task::class);
}

public function notes()
{
    return $this->hasMany(Note::class);
}

public function sessions()
{
    return $this->hasMany(Session::class);
}

public function memoryVersions()
{
    return $this->hasMany(MemoryVersion::class)
        ->orderByDesc('version');
}

public function commits()
{
    return $this->belongsToMany(Commit::class, 'branch_commits');
}
```

Je recommande également des Enums PHP pour les statuts, les types de notes et les types d'événements. Cela évitera de disperser des chaînes de caractères dans toute l'application.

# 5. Les services et Actions à développer

C'est ici que nous allons donner une véritable structure au code.

Je te conseille de distinguer les Services, les Actions et les Jobs.

- Service : encapsule une responsabilité technique ou métier réutilisable.
- Action : exécute une opération métier précise.
- Job : exécute une tâche de manière asynchrone.

## 5.1. Module Git

Priorité absolue

```
Infrastructure/Git/
│
├── Contracts/
│   └── GitClientInterface.php
│
├── Clients/
│   └── NativeGitClient.php
│
├── DTOs/
│   ├── GitBranchData.php
│   ├── GitCommitData.php
│   ├── GitStatusData.php
│   └── GitWorktreeData.php
│
└── Services/
    ├── GitRepositoryInspector.php
    ├── GitBranchReader.php
    ├── GitCommitReader.php
    ├── GitDiffReader.php
    ├── GitWorktreeReader.php
    └── GitStatusReader.php
```

### `GitClientInterface`

Je veux que l'application ne soit pas directement dépendante d'une seule implémentation de Git.

```
interface GitClientInterface
{
    public function isRepository(string $path): bool;

    public function getCurrentBranch(string $path): ?string;

    public function getBranches(string $path): array;

    public function getCommits(
        string $path,
        ?string $branch = null
    ): array;

    public function getStatus(string $path): array;

    public function getWorktrees(string $path): array;

    public function getDiff(
        string $path,
        string $from,
        string $to
    ): string;
}
```

`NativeGitClient` utilisera Symfony Process pour exécuter les commandes Git.

Important : ne construis jamais une commande Git en concaténant directement des entrées utilisateur. Utilise les arguments séparés de Symfony Process, des chemins validés et des délais d'exécution.

## 5.2. Module Projects

```
Application/Projects/
│
├── Actions/
│   ├── RegisterProject.php
│   ├── UpdateProject.php
│   ├── RemoveProject.php
│   └── DiscoverRepositories.php
│
└── Services/
    └── ProjectDiscoveryService.php
```

## 5.3. Module Branches

```
Application/Branches/
│
├── Actions/
│   ├── RegisterBranch.php
│   ├── UpdateBranch.php
│   ├── SwitchBranch.php
│   ├── DeleteBranchRecord.php
│   └── SyncBranches.php
│
└── Services/
    ├── BranchDiscoveryService.php
    ├── BranchTrackingService.php
    └── BranchLifecycleService.php
```

## 5.4. Module Memory

```
Application/Memory/
│
├── Actions/
│   ├── CreateBranchMemory.php
│   ├── UpdateBranchMemory.php
│   ├── AddBranchNote.php
│   ├── CreateBranchTask.php
│   ├── CompleteBranchTask.php
│   ├── RestoreMemoryVersion.php
│   └── ApproveMemoryProposal.php
│
└── Services/
    ├── BranchMemoryService.php
    ├── MemoryVersionService.php
    ├── MemoryContextBuilder.php
    └── MemorySearchService.php
```

`MemoryContextBuilder` sera particulièrement important.

Il devra construire un contexte pertinent sans transmettre tout l'historique à l'agent.

Par exemple :

```
$context = $memoryContextBuilder->build(
    branch: $branch,
    includeTasks: true,
    includeNotes: true,
    includeRecentSessions: true,
    includeRecentCommits: true,
);
```

## 5.5. Module Sessions

```
Application/Sessions/
│
├── Actions/
│   ├── StartSession.php
│   ├── PauseSession.php
│   ├── ResumeSession.php
│   └── CompleteSession.php
│
└── Services/
    ├── SessionTracker.php
    └── SessionSummaryService.php
```

## 5.6. Module AI

```
Application/AI/
│
├── Actions/
│   ├── GenerateBranchDescription.php
│   ├── AnalyzeBranchChanges.php
│   ├── GenerateSessionSummary.php
│   └── PrepareBranchResume.php
│
└── Services/
    ├── AIProposalService.php
    ├── AIContextBuilder.php
    └── AIResponseValidator.php
```

Je garderais le fournisseur IA derrière une interface, par exemple `AIProviderInterface`, mais je ne développerais pas immédiatement une intégration directe à plusieurs fournisseurs.

Pour le MVP, tes agents externes sont les principaux producteurs d'intelligence.

# 6. Événements Laravel et Jobs asynchrones

Je recommande de mettre en place une architecture événementielle.

L'objectif est d'éviter que la détection Git, la mise à jour de la mémoire et les propositions IA soient fortement couplées.

## 6.1. Événements métier

Je créerais ces événements :

```
Domain/Events/
│
├── ProjectRegistered.php
├── RepositoryDiscovered.php
├── BranchDetected.php
├── BranchCreated.php
├── BranchSwitched.php
├── BranchDeleted.php
├── CommitDetected.php
├── BranchMerged.php
├── MemoryCreated.php
├── MemoryUpdated.php
├── SessionStarted.php
├── SessionCompleted.php
├── TaskCompleted.php
└── ProposalCreated.php
```

Exemple :

```
final class BranchSwitched
{
    public function __construct(
        public readonly Worktree $worktree,
        public readonly ?Branch $previousBranch,
        public readonly Branch $currentBranch,
    ) {}
}
```

Lorsqu'un événement est déclenché, plusieurs listeners peuvent réagir.

Par exemple :

```
BranchSwitched
    |
    ├── UpdateWorktreeState
    |
    ├── RecordBranchActivity
    |
    ├── ResumeOrStartSession
    |
    └── NotifyDesktopInterface
```

Attention à une distinction importante :

- `BranchSwitched` est un événement métier interne.
- `GitEventReceived` est un événement technique provenant du système de surveillance.

Le premier représente ce qui s'est passé dans ton application. Le second représente ce que le collecteur a observé.

## 6.2. Jobs à créer

Je créerais les Jobs suivants :

| Job                            | Responsabilité                         |
| ------------------------------ | -------------------------------------- |
| `ProcessGitEventJob`           | Traiter un événement Git               |
| `SyncRepositoryJob`            | Synchroniser un dépôt                  |
| `ScanRepositoryBranchesJob`    | Découvrir les branches                 |
| `SyncRepositoryCommitsJob`     | Synchroniser les commits               |
| `GenerateBranchDescriptionJob` | Générer une proposition de description |
| `AnalyzeBranchChangesJob`      | Analyser les différences               |
| `GenerateSessionSummaryJob`    | Résumer une session                    |
| `BuildBranchResumeContextJob`  | Préparer la reprise                    |
| `CleanupOldEventsJob`          | Nettoyer les événements obsolètes      |

### Exemple de flux asynchrone



flowchart TD
    A["Git Event Received"] --> B["Persist Event"]
    B --> C["ProcessGitEventJob"]
    C --> D["Update Repository State"]
    D --> E["Dispatch Branch Event"]
    E --> F["Update Branch Activity"]
    F --> G["Analyze Relevant Changes"]
    G --> H["Create AI Proposal"]
    H --> I["Await User or Agent"]
    I --> J["Approve or Reject"]
    J --> K["Update Memory Version"]


Pour le MVP, utilise le driver `database` de Laravel Queue.

Il ne faut pas installer Redis simplement pour faire fonctionner quelques tâches locales.

La documentation Laravel prévoit justement le traitement asynchrone via des Jobs et des workers.&#x20;

[image](https://www.google.com/s2/favicons?domain=https://laravel.com\&sz=32)

Laravel+1



# 7. Surveillance Git : implémentation concrète

C'est le mécanisme qui fera vivre l'application.

Je propose trois composants.

## 7.1. Le collecteur d'événements

Classe :

```
Infrastructure/Watcher/
    GitEventCollector.php
```

Sa responsabilité est de recevoir les événements provenant des différentes sources.

```
interface GitEventSourceInterface
{
    public function start(): void;

    public function stop(): void;
}
```

Deux implémentations :

```
GitHookEventSource.php
FilesystemEventSource.php
```

Le collecteur ne doit pas contenir de logique métier. Il transmet les événements à une Action :

```
RecordGitEvent::run($event);
```

## 7.2. Git Hooks

Je créerais un script compagnon qui sera installé dans chaque dépôt.

Structure :

```
resources/
└── git-hooks/
    ├── post-checkout
    ├── post-commit
    ├── post-merge
    ├── post-rewrite
    └── common.sh
```

Le principe :

1. Git exécute le hook.
2. Le hook récupère les informations utiles.
3. Il appelle un petit collecteur local.
4. Le collecteur enregistre l'événement.
5. Laravel le traite ultérieurement.

Le hook ne doit pas attendre une réponse de l'IA.

Je recommande aussi d'utiliser un `core.hooksPath` géré par Git Memory lorsque c'est possible, mais uniquement après avoir vérifié et préservé les hooks existants. Une autre option consiste à installer des hooks relais qui exécutent les hooks utilisateur d'origine.

Git fournit notamment les hooks `post-checkout`, `post-commit` et `post-merge`. Le premier permet de distinguer un changement de branche d'une extraction de fichiers grâce à son troisième argument.&#x20;

[image](https://www.google.com/s2/favicons?domain=https://git-scm.com\&sz=32)

githooks Documentation+1



## 7.3. Filesystem watcher

Le watcher doit surveiller les modifications pertinentes dans :

```
.git/HEAD
.git/refs/
.git/packed-refs
.git/worktrees/
```

Attention : `.git` peut être un fichier qui pointe vers un autre répertoire, notamment avec les worktrees et certains sous-modules.

Il ne faut donc jamais supposer que `.git` est systématiquement un dossier.

Je recommande une interface indépendante du système :

```
interface RepositoryWatcherInterface
{
    public function watch(string $repositoryPath): void;

    public function unwatch(string $repositoryPath): void;
}
```

On pourra utiliser `watchexec` comme moteur externe optionnel ou développer des adaptateurs natifs.

Le watcher détecte un changement, mais ne déduit pas directement la signification métier de celui-ci. Il demande ensuite à `GitClientInterface` de relire l'état réel du dépôt.

## 7.4. Synchronisation de secours

Commande :

```
php artisan git-memory:sync
```

Elle parcourt les dépôts enregistrés et compare :

- Les branches présentes.
- La branche active de chaque worktree.
- Les derniers commits.
- Les références supprimées.
- Les fusions détectables.

Elle corrige les événements manqués.

C'est essentiel : les hooks et le watcher sont des mécanismes de notification, tandis que l'état réel du dépôt reste la source de vérité.

# 8. API REST : préparer les intégrations futures

Puisque tu as choisi MCP + API REST, je recommande de construire l'API dès le début.

Même si l'interface Desktop utilise principalement les services Laravel, l'API permettra plus tard de développer :

- Une application mobile.
- Une interface Web distante.
- Une extension VS Code.
- Des intégrations avec d'autres outils.

## 8.1. Endpoints

Je versionnerais les routes :

```
/api/v1/
```

### Projects

| Méthode | Endpoint              | Action                |
| ------- | --------------------- | --------------------- |
| GET     | `/projects`           | Liste des projets     |
| POST    | `/projects`           | Enregistrer un projet |
| GET     | `/projects/{project}` | Détail                |
| PATCH   | `/projects/{project}` | Modifier              |
| DELETE  | `/projects/{project}` | Retirer du suivi      |

### Repositories

```
GET    /projects/{project}/repositories
POST   /projects/{project}/repositories
POST   /repositories/{repository}/sync
GET    /repositories/{repository}/status
```

### Branches

```
GET    /projects/{project}/branches
GET    /branches/{branch}
PATCH  /branches/{branch}
GET    /branches/{branch}/history
GET    /branches/{branch}/commits
```

### Memory

```
GET    /branches/{branch}/memory
POST   /branches/{branch}/memory
GET    /branches/{branch}/memory/versions
POST   /branches/{branch}/memory/restore
```

### Tasks

```
GET    /branches/{branch}/tasks
POST   /branches/{branch}/tasks
PATCH  /tasks/{task}
POST   /tasks/{task}/complete
```

### Sessions

```
GET    /branches/{branch}/sessions
POST   /branches/{branch}/sessions
POST   /sessions/{session}/complete
POST   /sessions/{session}/pause
```

### Proposals

```
GET    /proposals
GET    /proposals/{proposal}
POST   /proposals/{proposal}/approve
POST   /proposals/{proposal}/reject
```

### Synchronisation

```
POST   /repositories/{repository}/events
POST   /repositories/{repository}/sync
GET    /system/health
```

Pour les opérations de création, modification et suppression, utilise des Form Requests, des API Resources et les Actions métier correspondantes.

### Authentification

Pour le MVP local, je recommande :

- Interface Web : session Laravel avec protection CSRF.
- API locale : jeton Sanctum.
- Hooks : jeton spécifique au collecteur, avec accès limité à l'enregistrement d'événements.
- MCP STDIO : processus local autorisé.
- MCP HTTP : jeton distinct et permissions spécifiques.

Même sur `127.0.0.1`, une API ne doit pas accepter n'importe quelle requête provenant d'un navigateur ou d'un programme local.

# 9. Serveur MCP : classes et outils

C'est une partie que je développerais après avoir stabilisé les services métier et l'API.

Je recommande d'utiliser le package officiel :

```
composer require laravel/mcp
```

Laravel MCP fournit les abstractions pour créer des serveurs, outils, ressources et prompts, avec des transports locaux et HTTP.&#x20;

[image](https://www.google.com/s2/favicons?domain=https://laravel.com\&sz=32)

Laravel+1



## 9.1. Structure

```
app/Mcp/
│
├── Servers/
│   └── GitMemoryServer.php
│
├── Tools/
│   ├── ListProjectsTool.php
│   ├── GetProjectContextTool.php
│   ├── ListBranchesTool.php
│   ├── GetBranchContextTool.php
│   ├── RegisterBranchTool.php
│   ├── UpdateBranchContextTool.php
│   ├── AddBranchNoteTool.php
│   ├── AddBranchTaskTool.php
│   ├── CompleteBranchTaskTool.php
│   ├── RecordSessionSummaryTool.php
│   └── PrepareBranchResumeTool.php
│
├── Resources/
│   ├── ProjectResource.php
│   ├── BranchResource.php
│   ├── BranchHistoryResource.php
│   └── SessionResource.php
│
└── Prompts/
    ├── ResumeDevelopmentPrompt.php
    └── DocumentBranchPrompt.php
```

## 9.2. Serveur MCP

Voici la structure conceptuelle :

```
namespace App\Mcp\Servers;

use Laravel\Mcp\Server;

class GitMemoryServer extends Server
{
    protected string $serverName = 'Git Memory';

    protected string $serverVersion = '1.0.0';

    protected array $tools = [
        // Classes des outils
    ];

    protected array $resources = [
        // Classes des ressources
    ];

    protected array $prompts = [
        // Classes des prompts
    ];
}
```

Les propriétés exactes et attributs doivent suivre la version installée de `laravel/mcp` et son générateur Artisan. Il ne faut pas recopier aveuglément une signature d'une ancienne version.

## 9.3. Les outils MCP et leur contrat

Je te propose ces onze outils.

| Outil                    | Entrées principales                   | Sortie                     |
| ------------------------ | ------------------------------------- | -------------------------- |
| `list_projects`          | filtres                               | Projets                    |
| `get_project_context`    | `project_id`                          | Contexte projet            |
| `list_branches`          | `project_id`, `status`                | Branches                   |
| `get_branch_context`     | `branch_id`                           | Mémoire                    |
| `register_branch`        | `repository_id`, `name`, `purpose`    | Branche créée              |
| `update_branch_context`  | `branch_id`, `summary`, `tasks`       | Proposition ou mise à jour |
| `add_branch_note`        | `branch_id`, `content`, `type`        | Note                       |
| `add_branch_task`        | `branch_id`, `title`                  | Tâche                      |
| `complete_branch_task`   | `task_id`, `evidence`                 | Tâche mise à jour          |
| `record_session_summary` | `branch_id`, `summary`, `next_action` | Session actualisée         |
| `prepare_branch_resume`  | `branch_id`                           | Contexte de reprise        |

Je conseille d'accepter de préférence les identifiants stables, et non simplement les noms de branches, car plusieurs dépôts peuvent avoir une branche `feature/auth`.

## 9.4. Exemple : `get_branch_context`

Contrat :

```
{
  "branch_id": "uuid",
  "include_tasks": true,
  "include_notes": true,
  "include_sessions": true
}
```

L'outil appelle :

```
GetBranchContext::run(
    branchId: $branchId,
    includeTasks: $includeTasks,
    includeNotes: $includeNotes,
    includeSessions: $includeSessions,
);
```

Il retourne un objet structuré contenant :

- Le projet.
- Le dépôt.
- La branche.
- Son objectif.
- Le résumé actuel.
- Les tâches en attente.
- Les dernières notes.
- Les dernières sessions.
- Les commits récents.

## 9.5. Exemple : `update_branch_context`

Je déconseille une mise à jour directe et aveugle.

L'outil doit pouvoir recevoir :

```
{
  "branch_id": "uuid",
  "objective": "Ajouter les paiements partiels",
  "summary": "Le formulaire de versement est implémenté.",
  "completed_work": [
    "Création du modèle Payment",
    "Création du formulaire"
  ],
  "remaining_work": [
    "Validation du solde restant"
  ],
  "next_action": "Ajouter la validation du montant."
}
```

Puis :

1. Vérifier que la branche existe.
2. Vérifier que l'agent a accès au dépôt.
3. Comparer la proposition à la mémoire actuelle.
4. Créer une `AiProposal`.
5. Si l'opération est autorisée automatiquement, l'appliquer.
6. Sinon, attendre ta validation.
7. Enregistrer une nouvelle version de mémoire.

Le serveur MCP doit retourner explicitement si la modification a été appliquée ou reste en attente.

## 9.6. Les prompts MCP

Je créerais deux prompts réutilisables.

`resume_development`

Instructions pour que l'agent récupère le contexte et reprenne proprement une branche.

`document_current_work`

Instructions pour que l'agent synthétise ce qu'il vient de développer, sans confondre les modifications réelles avec ses intentions initiales.

Ces prompts sont des aides à l'agent, pas des garanties de véracité.

## 9.7. Les deux transports

Dans les routes MCP :

```
use Laravel\Mcp\Facades\Mcp;
use App\Mcp\Servers\GitMemoryServer;

Mcp::web('/mcp', GitMemoryServer::class)
    ->middleware([
        // Authentification locale
    ]);

Mcp::local('git-memory', GitMemoryServer::class);
```

Le serveur HTTP sera utilisé par les clients qui savent se connecter à une URL MCP.

Le serveur STDIO sera lancé comme processus local par les agents qui le prennent en charge.

La documentation officielle présente précisément ces deux modes avec `Mcp::web()` et `Mcp::local()`.&#x20;

[image](https://www.google.com/s2/favicons?domain=https://laravel.com\&sz=32)

Laravel+1



Important : ne crée pas une seconde implémentation des outils pour STDIO et HTTP. Les deux doivent utiliser le même `GitMemoryServer`.

# 10. Commandes Artisan : préparer le développement

Je te propose de créer tes classes par lots, plutôt que de générer tout le système d'un coup.

## 10.1. Initialisation du projet

```
laravel new git-memory

cd git-memory

php artisan install:api

composer require laravel/mcp

php artisan vendor:publish
```

Pour `vendor:publish`, sélectionne les fichiers publiables de Laravel MCP lorsque le package le demande.

Ensuite, installe NativePHP Desktop selon la version choisie :

```
php artisan native:install
```

La documentation NativePHP décrit le cycle de vie de l'application, notamment le démarrage du serveur Laravel, les migrations et le `NativeAppServiceProvider`.&#x20;

[image](https://www.google.com/s2/favicons?domain=https://nativephp.com\&sz=32)

NativePHP+1



## 10.2. Génération des modèles et migrations

```
php artisan make:model Project -m
php artisan make:model Repository -m
php artisan make:model Worktree -m
php artisan make:model Branch -m
php artisan make:model Commit -m
php artisan make:model MemoryVersion -m
php artisan make:model Session -m
php artisan make:model Task -m
php artisan make:model Note -m
php artisan make:model GitEvent -m
php artisan make:model AiProposal -m
php artisan make:model AgentConnection -m
php artisan make:model AgentActivityLog -m
```

Pour la table pivot :

```
php artisan make:migration create_branch_commits_table
```

## 10.3. Génération des Actions

Laravel ne possède pas de commande Artisan native universelle pour générer des Actions métier personnalisées.

Tu peux les créer directement avec ton IDE ou utiliser un générateur personnalisé.

Je recommande de ne pas installer un package supplémentaire uniquement pour générer ces classes.

## 10.4. Génération des événements

```
php artisan make:event BranchDetected
php artisan make:event BranchCreated
php artisan make:event BranchSwitched
php artisan make:event CommitDetected
php artisan make:event BranchMerged
php artisan make:event MemoryUpdated
php artisan make:event SessionStarted
php artisan make:event SessionCompleted
php artisan make:event ProposalCreated
```

## 10.5. Génération des Jobs

```
php artisan make:job ProcessGitEventJob
php artisan make:job SyncRepositoryJob
php artisan make:job ScanRepositoryBranchesJob
php artisan make:job SyncRepositoryCommitsJob
php artisan make:job GenerateBranchDescriptionJob
php artisan make:job AnalyzeBranchChangesJob
php artisan make:job GenerateSessionSummaryJob
php artisan make:job BuildBranchResumeContextJob
php artisan make:job CleanupOldEventsJob
```

## 10.6. Génération des commandes Artisan

Je créerais ces commandes :

```
php artisan make:command GitMemoryInstallCommand
php artisan make:command GitMemoryStartCommand
php artisan make:command GitMemoryStopCommand
php artisan make:command GitMemorySyncCommand
php artisan make:command GitMemoryWatchCommand
php artisan make:command GitMemoryHooksInstallCommand
php artisan make:command GitMemoryHooksRemoveCommand
php artisan make:command GitMemoryProjectDiscoverCommand
php artisan make:command GitMemoryMcpConfigCommand
php artisan make:command GitMemoryHealthCommand
```

Voici leurs responsabilités :

| Commande                   | Utilisation                   |
| -------------------------- | ----------------------------- |
| `git-memory:install`       | Initialiser Git Memory        |
| `git-memory:start`         | Démarrer les services locaux  |
| `git-memory:stop`          | Arrêter les services          |
| `git-memory:sync`          | Réconcilier les dépôts        |
| `git-memory:watch`         | Démarrer la surveillance      |
| `git-memory:hooks-install` | Installer les hooks           |
| `git-memory:hooks-remove`  | Retirer les hooks             |
| `git-memory:discover`      | Découvrir les projets         |
| `git-memory:mcp-config`    | Générer une configuration MCP |
| `git-memory:health`        | Vérifier l'état des services  |

Ces commandes sont des commandes personnalisées à développer, pas des commandes déjà fournies par Laravel.

## 10.7. Génération du serveur MCP

Avec Laravel MCP :

```
php artisan make:mcp-server GitMemoryServer
```

Puis les outils :

```
php artisan make:mcp-tool ListProjectsTool
php artisan make:mcp-tool GetProjectContextTool
php artisan make:mcp-tool ListBranchesTool
php artisan make:mcp-tool GetBranchContextTool
php artisan make:mcp-tool RegisterBranchTool
php artisan make:mcp-tool UpdateBranchContextTool
php artisan make:mcp-tool AddBranchNoteTool
php artisan make:mcp-tool AddBranchTaskTool
php artisan make:mcp-tool CompleteBranchTaskTool
php artisan make:mcp-tool RecordSessionSummaryTool
php artisan make:mcp-tool PrepareBranchResumeTool
```

Ces générateurs sont à vérifier avec `php artisan list` après installation de la version du package : les noms et options disponibles peuvent évoluer.

# 11. Intégration NativePHP Desktop

Je recommande de faire de NativePHP une couche de distribution et d'interaction avec le système d'exploitation.

Il ne doit pas devenir le cœur métier.

## Responsabilités Desktop

- Afficher la fenêtre principale.
- Gérer le démarrage et la fermeture.
- Afficher les notifications natives.
- Fournir l'accès aux dossiers.
- Gérer les raccourcis globaux.
- Contrôler les services locaux.
- Proposer un accès rapide à la branche active.

### Cycle de démarrage


flowchart TD
    A["Lancement de Git Memory"] --> B["NativePHP démarre"]
    B --> C["Laravel démarre"]
    C --> D["Vérifier SQLite et migrations"]
    D --> E["Initialiser Git Memory Core"]
    E --> F["Démarrer Event Collector"]
    F --> G["Démarrer Git Watcher"]
    G --> H["Démarrer Queue Worker"]
    H --> I["Démarrer la synchronisation initiale"]
    I --> J["Afficher le Dashboard"]


Il faut toutefois distinguer le démarrage de l'application et celui d'un véritable service système.

NativePHP lance son environnement Laravel lorsque l'application démarre. Cela ne garantit pas à lui seul que le watcher, les workers et le serveur MCP HTTP resteront actifs après fermeture de la fenêtre.

Pour le MVP, je recommande :

- Desktop ouvert : Core, watcher et queue worker actifs.
- Desktop fermé : arrêt propre des services supervisés.
- MCP STDIO : lancé indépendamment par l'agent.
- MCP HTTP : disponible tant que le serveur local est actif.

On pourra ensuite développer un service système persistant si le besoin se confirme.

## Notifications Desktop

Je prévoirais quatre types de notifications :

1. Nouvelle branche détectée.
2. Branche reprise après une longue période.
3. Proposition IA à valider.
4. Branche inactive depuis longtemps.

L'utilisateur doit pouvoir désactiver chaque catégorie.

# 12. Ordre réel d'implémentation : les sprints

Voici l'ordre que je suivrais si je développais Git Memory avec toi.

## Roadmap technique

Ordre recommandé — estimation indicative pour un développeur travaillant régulièrement sur le projet.

#### 01

Initialisation et fondations

2–3 jours

Laravel, SQLite, structure modulaire, configuration NativePHP, premiers tests.

#### 02

Intégration Git

3–4 jours

GitClientInterface, NativeGitClient, découverte des dépôts, branches, commits et worktrees.

#### 03

Modèle de données

3–4 jours

Toutes les migrations prioritaires, modèles Eloquent, relations, enums et factories.

#### 04

Mémoire des branches

3–4 jours

Fiches, descriptions, notes, tâches, versions et historique.

#### 05

Surveillance Git

4–5 jours

Hooks, watcher, Event Collector, idempotence et synchronisation de secours.

#### 06

Sessions et reprise

2–3 jours

Suivi des sessions, résumés, prochaine action et génération du contexte de reprise.

#### 07

API REST

2–3 jours

Routes v1, contrôleurs, Form Requests, Resources, authentification et tests.

#### 08

Serveur MCP

3–4 jours

Serveur, outils, ressources, prompts, STDIO, HTTP et permissions.

#### 09

Intelligence hybride

3–4 jours

Propositions IA, validation, historique et actualisation des mémoires.

#### 10

Interface Desktop/Web

4–6 jours

Dashboard, projets, branches, recherche, notifications et paramètres.

#### 11

Tests et sécurité

3–4 jours

Tests d'intégration Git, MCP, API, Windows, erreurs et restauration.

#### 12

Packaging et distribution

3–4 jours

Build Desktop, configuration locale, démarrage, sauvegardes et documentation.

Estimation totale

# 35–48 jours

Estimation indicative, hors interruptions et apprentissage de nouvelles API. Les sprints pourront être ajustés après les premiers tests.

Je te conseille de ne pas attendre le Sprint 10 pour avoir une interface utilisable.

Dès le Sprint 3, construis une interface simple permettant de vérifier les données. Cela facilitera énormément le débogage.

# 13. Stratégie de tests

Je ne veux pas que les tests soient ajoutés uniquement à la fin.

Git Memory doit être testé avec de vrais dépôts Git temporaires.

## 13.1. Tests unitaires

| Classe                   | Ce qu'il faut tester          |
| ------------------------ | ----------------------------- |
| `NativeGitClient`        | Résultats des commandes Git   |
| `BranchDiscoveryService` | Découverte des branches       |
| `BranchMemoryService`    | Création et actualisation     |
| `MemoryVersionService`   | Historisation                 |
| `SessionTracker`         | Cycle de vie des sessions     |
| `MemoryContextBuilder`   | Construction du contexte      |
| `GitEventCollector`      | Enregistrement des événements |

## 13.2. Tests d'intégration

Je créerais des dépôts temporaires pendant les tests :

```
it('detects a newly created git branch', function () {
    $repository = createTemporaryGitRepository();

    // Créer une branche avec Git
    // Exécuter la synchronisation
    // Vérifier que la branche existe en base
});
```

Autres scénarios :

- Changer de branche.
- Créer un commit.
- Supprimer une branche.
- Créer deux worktrees.
- Recréer une branche supprimée.
- Détecter une fusion.
- Recevoir deux fois le même événement.
- Reprendre une branche avec une ancienne mémoire.

## 13.3. Tests MCP

Il faudra tester :

- L'enregistrement d'une branche.
- La lecture d'une mémoire.
- La mise à jour d'une mémoire.
- La création d'une proposition.
- Le refus d'une proposition.
- La validation d'une proposition.
- L'accès à un projet non autorisé.
- La communication STDIO.
- La communication HTTP.

Laravel MCP dispose de mécanismes de test et d'inspection des serveurs MCP.&#x20;

[image](https://www.google.com/s2/favicons?domain=https://laravel.com\&sz=32)

Laravel+1



# 14. Les cinq premières fonctionnalités à livrer

Je voudrais insister sur un point : même si nous avons défini 12 sprints, il faut pouvoir valider la valeur du produit très tôt.

Je construirais une première version utilisable après les cinq premières fonctionnalités :

Git Memory — First usable version

Objectif initial

1. Enregistrer un dépôt

   Tu sélectionnes un dossier contenant un projet Git.
2. Détecter les branches

   Git Memory récupère les branches existantes et surveille les changements.
3. Documenter les branches

   Tu peux saisir un objectif et conserver une description.
4. Consulter l'historique

   Tu retrouves les commits et les dernières activités.
5. Reprendre un travail

   Tu retrouves le contexte d'une branche et sa prochaine action.

Ensuite seulement, je brancherais MCP et l'intelligence artificielle.

Pourquoi ? Parce que si la mémoire métier est mal conçue, l'IA ne fera qu'automatiser la production d'informations mal structurées.

# 15. Quelques décisions à figer dans le code

Voici les décisions que je considérerais comme des règles d'architecture non négociables :

| Sujet       | Règle                                         |
| ----------- | --------------------------------------------- |
| Git         | Source de vérité pour les faits techniques    |
| Mémoire     | Source de vérité pour le contexte documenté   |
| IA          | Productrice de propositions                   |
| Développeur | Autorité finale sur les décisions importantes |
| MCP         | Interface pour les agents                     |
| REST        | Interface pour les applications               |
| SQLite      | Stockage local principal                      |
| Events      | Découplage des traitements                    |
| Jobs        | Traitements asynchrones                       |
| Desktop     | Couche d'interaction et de distribution       |

Un dernier point concernant SQLite : il faudra activer et vérifier FTS5 dans l'environnement PHP embarqué par NativePHP, et pas uniquement dans ton PHP de développement. Les capacités de SQLite peuvent varier selon la compilation utilisée.

# 16. Documentation technique à maintenir

Je te conseille de créer un dossier `docs/` dès le début.

```
docs/
│
├── architecture/
│   ├── overview.md
│   ├── domain-modules.md
│   ├── database-schema.md
│   └── event-flow.md
│
├── git/
│   ├── repository-discovery.md
│   ├── hooks.md
│   ├── watcher.md
│   └── worktrees.md
│
├── mcp/
│   ├── server.md
│   ├── tools.md
│   ├── resources.md
│   └── agent-configuration.md
│
├── api/
│   └── endpoints.md
│
├── desktop/
│   └── nativephp.md
│
└── development/
    ├── roadmap.md
    ├── conventions.md
    └── testing.md
```

Cette documentation servira également à tes agents de codage. Elle évitera qu'ils inventent des services, des relations ou des conventions déjà définis.

# 17. Références techniques officielles

Voici les documentations sur lesquelles je baserais l'implémentation :

[image](https://www.google.com/s2/favicons?domain=https://laravel.com\&sz=32)

Laravel 13

[Structure et organisation du projet](https://laravel.com/framework/docs/structure?utm_source=chatgpt.com)[Migrations et SQLite](https://laravel.com/framework/docs/database/migrations?utm_source=chatgpt.com)[Queues et Jobs](https://laravel.com/framework/docs/queues?utm_source=chatgpt.com)

[image](https://www.google.com/s2/favicons?domain=https://laravel.com\&sz=32)

Laravel MCP

[Documentation officielle MCP](https://laravel.com/framework/docs/mcp?trk=public_post_comment-text\&utm_source=chatgpt.com)[Guide de démarrage MCP](https://laravel.com/blog/laravel-mcp-a-complete-guide?utm_source=chatgpt.com)

[image](https://www.google.com/s2/favicons?domain=https://nativephp.com\&sz=32)

NativePHP Desktop

[Cycle de vie de l'application](https://nativephp.com/docs/desktop/2/the-basics/app-lifecycle?utm_source=chatgpt.com)

[image](https://www.google.com/s2/favicons?domain=https://git-scm.com\&sz=32)

Git

[Documentation officielle des Git Hooks](https://git-scm.com/docs/githooks?utm_source=chatgpt.com)

# 18. Par quoi commencer concrètement ?

Je te propose de ne pas demander à ton agent de codage de développer les 12 sprints en une seule fois.

Il faut travailler avec des lots de développement bien délimités.

Voici le premier lot que je lui confierais :

Lot 01 — Foundation & Git Discovery

À développer en premier

Objectif : disposer d'un noyau Laravel capable d'enregistrer des projets et de découvrir leurs dépôts, branches et worktrees.

Livrables :

- Initialisation Laravel et SQLite.
- Architecture modulaire.
- Modèles Project, Repository, Worktree et Branch.
- Migrations et relations.
- `GitClientInterface`.
- `NativeGitClient`.
- `ProjectDiscoveryService`.
- `BranchDiscoveryService`.
- Commande `git-memory:discover`.
- Tests Pest avec de vrais dépôts Git temporaires.

Hors périmètre :

- IA.
- MCP.
- Interface graphique complète.
- Surveillance automatique.

  &#x20;Copier le prompt du premier lot

Ma recommandation : commence par ce premier lot, valide qu'il fonctionne sur Windows avec tes vrais dépôts Laravel et Flutter, puis passe à la mémoire des branches.

C'est une fondation suffisamment solide pour que Git Memory devienne progressivement ton compagnon de développement, et non un simple tableau de bord Git supplémentaire.