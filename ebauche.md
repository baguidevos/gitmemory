# Git Memory — Architecture technique et cahier des charges du MVP



Architecture proposée

Local-first

MCP natif



Je retiens tes trois choix :

- Plateforme : Desktop + Web.
- Automatisation : hybride, avec intervention humaine lorsque nécessaire.
- Stockage : local, sans dépendance obligatoire à un service cloud.

Je vais concevoir Git Memory comme un véritable outil de développement personnel, capable de fonctionner avec plusieurs projets, plusieurs dépôts Git et plusieurs agents de codage.

Il y a cependant une décision architecturale importante : je ne construirais pas deux applications indépendantes, une Web et une Desktop.

Je construirais un seul cœur applicatif Laravel, avec plusieurs interfaces d'accès.

Cela évitera de maintenir deux systèmes, deux bases de données et deux implémentations de la logique métier.

# 1. Vision générale du produit

# Git Memory

## Never lose the context of your code.

[FluxGit - Let AI agents use Git. You approve every write.](https://images.openai.com/static-rsc-4/yELsavB5g1SmMSLA37xWtld4DMd-XJbDk_76Sz9HZynzRKLoUREdGU1GhuVwjIq2HBceXfqn_tn_I1YQhXzVnmZcvEWYnisXvDmSGsfpGChfjH5ompqt5D48GUM_gbGJO27sPaGoxP6oy3hjKznVw1BElGqodECPWH-c-D29_I4?purpose=inline)

[fluxgit.com](https://fluxgit.com/?utm_source=chatgpt.com)

La promesse du produit :

Savoir à tout moment ce que tu fais sur chaque projet, pourquoi tu l'as fait, où tu en es et comment reprendre ton travail avec n'importe quel agent de codage.

Git Memory ne doit pas être un nouveau client Git qui reproduit GitHub Desktop.

Il doit être une couche de mémoire contextuelle située au-dessus de Git.

Ses responsabilités principales seront :

1. Découvrir et suivre tes projets Git.
2. Détecter les changements de branches.
3. Conserver le contexte de chaque branche.
4. Suivre les sessions de développement.
5. Collaborer avec les agents IA via MCP.
6. Permettre de retrouver et de reprendre un ancien travail.

## Les principes fondamentaux

| Principe          | Décision                                             |
| ----------------- | ---------------------------------------------------- |
| Local-first       | Les données restent sur la machine                   |
| Git-compatible    | Aucun changement obligatoire aux dépôts              |
| Agent-agnostic    | Compatible avec plusieurs agents MCP                 |
| Human-in-the-loop | L'utilisateur garde le contrôle                      |
| Multi-project     | Plusieurs projets dans une seule application         |
| Extensible        | Possibilité d'ajouter des connecteurs ultérieurement |

# 2. Architecture technique globale

Je propose une architecture en quatre couches.

COUCHE 1 — Interfaces utilisateur

Desktop

NativePHP

Web

Laravel + Livewire

COUCHE 2 — Backend applicatif

Gestion des projets

Gestion Git

Mémoire contextuelle

Historique des sessions

Orchestration IA

Validation et permissions

COUCHE 3 — Services locaux

- Git CLI et Git Hooks
- Surveillance des dépôts
- Service d'événements
- Serveur MCP
- File de tâches et traitements asynchrones

COUCHE 4 — Persistance locale

SQLite

Données métier

Fichiers locaux

Journaux et snapshots

Les dépôts Git restent à leur emplacement habituel.

## 2.1. Stack technologique

Voici les technologies que je retiendrais.

| Partie                  | Technologie                    |
| ----------------------- | ------------------------------ |
| Backend                 | Laravel                        |
| Langage                 | PHP                            |
| Interface               | Livewire                       |
| Composants UI           | Filament ou Blade personnalisé |
| Desktop                 | NativePHP Desktop              |
| Web                     | Laravel Web                    |
| Base de données         | SQLite                         |
| Accès Git               | Symfony Process + Git CLI      |
| Surveillance            | Git Hooks + filesystem watcher |
| MCP                     | Laravel MCP                    |
| Tâches asynchrones      | Laravel Queue, driver database |
| Recherche               | SQLite FTS5                    |
| Tests                   | Pest                           |
| Gestion des dépendances | Composer + npm                 |

Pourquoi SQLite plutôt que PostgreSQL ?

Parce que ton objectif est de garder les informations sur ta machine. SQLite est largement suffisant pour un outil personnel de cette nature, avec une configuration simple et aucune dépendance à un serveur de base de données.

Je prévoirais toutefois une couche d'abstraction pour pouvoir évoluer vers PostgreSQL si le produit devient collaboratif.

## 2.2. Une précision importante sur Desktop + Web

Je ferais fonctionner Git Memory de cette manière :

Git Memory Desktop

Application native

Lance et contrôle les services locaux.

Git Memory Web

Navigateur

Accède à la même application via une adresse locale, par exemple `http://127.0.0.1:8765`.

Git Memory Core

Service local

Gère Git, les événements, les données et le MCP.

Cela signifie que :

- L'application Desktop et l'interface Web utilisent la même base SQLite.
- Les deux accèdent aux mêmes projets.
- Les deux utilisent les mêmes services métier.
- Tu peux ouvrir l'interface Web sans lancer l'application Desktop, à condition que le service local soit démarré.

Attention : dans cette architecture, « Web » signifie une interface Web hébergée localement. Ce n'est pas encore une application accessible depuis Internet ou depuis un autre ordinateur. Cette possibilité nécessiterait une synchronisation ou un service distant, que je ne mettrais pas dans le MVP.

Je recommande aussi que le service local soit indépendant de la fenêtre Desktop : fermer l'interface ne doit pas interrompre une analyse en cours.

# 3. Architecture interne : organiser proprement Laravel

Je ne mettrais pas toute la logique dans des contrôleurs ou des composants Livewire.

Je privilégierais une architecture modulaire inspirée de l'architecture hexagonale et des principes de Clean Architecture.

Voici les modules :

Modules métier

01

Project Management

Enregistrement, découverte et configuration des projets.

02

Git Integration

Branches, commits, diff, statuts et événements Git.

03

Context Memory

Descriptions, objectifs, décisions et historique des travaux.

04

Session Tracking

Suivi des sessions et reprise du développement.

05

AI Integration

Communication avec les agents et enrichissement des mémoires.

06

MCP Server

Exposition des ressources et outils aux agents.

07

Notifications

Alertes, rappels et validations.

### Exemple de structure de dossiers

```
app/
├── Domain/
│   ├── Projects/
│   │   ├── Models/
│   │   ├── Actions/
│   │   └── Events/
│   ├── Git/
│   │   ├── Actions/
│   │   ├── Services/
│   │   └── DTOs/
│   ├── Memory/
│   │   ├── Models/
│   │   ├── Actions/
│   │   └── Services/
│   ├── Sessions/
│   └── AI/
│
├── Infrastructure/
│   ├── Git/
│   ├── Filesystem/
│   ├── Database/
│   └── AI/
│
├── Application/
│   ├── Projects/
│   ├── Branches/
│   ├── Memory/
│   └── Sessions/
│
├── Http/
│   ├── Controllers/
│   └── Middleware/
│
└── Providers/
```

L'idée est de ne pas mélanger les responsabilités.

Par exemple :

- `GitRepository` sait communiquer avec Git.
- `RegisterBranch` sait enregistrer une branche.
- `GenerateBranchSummary` sait produire une synthèse.
- `UpdateBranchMemory` sait mettre à jour la mémoire.
- `GetBranchContext` sait restituer le contexte.

Un composant Livewire ne devrait pas exécuter lui-même des commandes Git ou appeler directement un fournisseur IA.

# 4. Le fonctionnement de la détection Git

C'est l'une des parties les plus importantes du projet.

Je ne miserais pas uniquement sur les Git Hooks.

Pourquoi ? Parce que tu peux avoir des dépôts déjà existants, plusieurs worktrees, des branches créées depuis différents outils ou des modifications effectuées directement depuis le terminal.

Je recommande une approche hybride.

## 4.1. Git Hooks

Git permet d'exécuter des scripts lorsqu'un événement se produit.

Quelques hooks intéressants :

| Hook            | Utilisation                                 |
| --------------- | ------------------------------------------- |
| `post-checkout` | Détecter un changement de branche           |
| `post-commit`   | Enregistrer un nouveau commit               |
| `post-merge`    | Détecter une fusion                         |
| `post-rewrite`  | Détecter certaines réécritures d'historique |

Attention : `post-checkout` est déclenché aussi lors de certains changements de fichiers, pas uniquement lors d'un changement de branche. Le hook fournit des arguments permettant de distinguer les situations.

Je recommande de créer un mécanisme d'installation et de désinstallation des hooks, sans écraser les hooks personnels déjà présents dans tes projets.

## 4.2. Surveillance des dépôts

Un service surveille également les répertoires Git.

Il peut détecter :

- Une nouvelle branche.
- Un changement de branche.
- Un nouveau commit.
- Une branche supprimée.
- Un changement de HEAD.
- Des modifications non commitées.

Je privilégierais un filesystem watcher natif, avec un contrôle périodique de secours.

## 4.3. Flux de traitement


flowchart TD
    A["Création ou changement de branche"] --> B["Git Hook / Filesystem Watcher"]
    B --> C["Local Event Collector"]
    C --> D["Identifier le projet et la branche"]
    D --> E{"Branche déjà connue ?"}
    E -->|Non| F["Créer la fiche de branche"]
    E -->|Oui| G["Enregistrer l'activité"]
    F --> H["Créer une tâche d'enrichissement"]
    G --> H
    H --> I["Construire le contexte Git"]
    I --> J["Agent IA ou demande de précision"]
    J --> K["Proposition de mise à jour"]
    K --> L{"Validation nécessaire ?"}
    L -->|Oui| M["Demander validation"]
    L -->|Non| N["Appliquer la mise à jour autorisée"]
    M --> N
    N --> O["Enregistrer l'historique"]


Une règle fondamentale : un événement Git ne doit jamais provoquer directement une modification irréversible de la mémoire.

On passe par un événement, une tâche, une proposition et une validation selon le niveau de confiance.

# 5. Le système de mémoire : le cœur du produit

Je distinguerais trois choses que beaucoup d'applications confondent :

1. Les faits observés par Git.
2. Les informations déclarées par le développeur.
3. Les résumés et déductions générés par l'IA.

Ces informations ne doivent pas avoir le même statut.

Par exemple, Git peut confirmer qu'un commit a été réalisé. Mais il ne peut pas confirmer que la fonctionnalité est terminée.

L'IA peut proposer que la fonctionnalité est terminée, mais c'est une interprétation.

### 5.1. Fiche de branche

Chaque branche doit posséder une fiche contenant :

| Champ              | Description           |
| ------------------ | --------------------- |
| `name`             | Nom de la branche     |
| `purpose`          | Objectif principal    |
| `description`      | Description détaillée |
| `status`           | État du travail       |
| `priority`         | Importance            |
| `parent_branch`    | Branche de référence  |
| `started_at`       | Date de début         |
| `last_activity_at` | Dernière activité     |
| `completed_at`     | Date de fin           |
| `next_action`      | Prochaine action      |
| `summary_version`  | Version du résumé     |

Je prévoirais ces statuts :

- `detected` : branche détectée, contexte inconnu.
- `planned` : objectif défini.
- `in_progress` : développement en cours.
- `paused` : travail suspendu.
- `completed` : travail terminé.
- `merged` : branche fusionnée.
- `abandoned` : travail abandonné.

La fusion doit être un état technique détecté, tandis que le statut fonctionnel peut rester distinct. Une branche fusionnée n'implique pas toujours que toutes les tâches prévues ont été réalisées.

### 5.2. Historique de mémoire

Je ne remplacerais jamais simplement l'ancienne description par la nouvelle.

Je conserverais les versions :

Historique de `feature/payment-integration`

1. Version 1 — 15 novembre

   Objectif initial : ajouter les paiements partiels.
2. Version 2 — 17 novembre

   Modèle de versement créé et formulaire commencé.
3. Version 3 — 20 novembre

   Ajout de la validation des montants et identification des tâches restantes.

Cela permettra de comprendre comment le travail a évolué.

### 5.3. Mémoire de session

Une session représente une période de travail sur un projet ou une branche.

Elle contient :

- Heure de début et de fin.
- Branche utilisée.
- Commits réalisés.
- Fichiers modifiés.
- Notes.
- Résumé de la session.
- Prochaine étape recommandée.

L'application peut proposer de clôturer une session après une période d'inactivité ou à la fermeture du projet.

Je ne considérerais cependant pas l'absence d'activité comme une preuve de fin de session : ce serait une suggestion, pas une certitude.

# 6. Architecture MCP : faire de Git Memory une mémoire externe pour les agents

C'est ici que je veux être particulièrement rigoureux.

Je ne veux pas que Git Memory soit dépendant d'un seul agent.

Il doit pouvoir fonctionner avec Codex, Claude Code, Cursor ou tout autre client compatible MCP.

## 6.1. Deux modes de communication

Je recommande d'exposer deux transports :

| Transport       | Utilisation                                                   |
| --------------- | ------------------------------------------------------------- |
| STDIO           | Connexion directe depuis un agent local                       |
| Streamable HTTP | Connexion depuis des clients compatibles via le service local |

Le transport STDIO est particulièrement intéressant pour les agents de codage qui lancent leurs propres serveurs MCP.

Le transport HTTP est utile pour centraliser le service et permettre plusieurs connexions locales.

Je recommande également de ne pas mélanger le protocole MCP avec les contrôleurs HTTP de l'interface. Le MCP doit constituer une véritable interface applicative indépendante.

## 6.2. Les outils MCP

Voici la liste que je retiendrais pour une première version.

| Outil                    | Rôle                             | Autorisation |
| ------------------------ | -------------------------------- | ------------ |
| `list_projects`          | Lister les projets               | Lecture      |
| `get_project_context`    | Récupérer la mémoire d'un projet | Lecture      |
| `list_branches`          | Lister les branches              | Lecture      |
| `get_branch_context`     | Lire le contexte d'une branche   | Lecture      |
| `register_branch`        | Enregistrer une branche          | Écriture     |
| `update_branch_context`  | Mettre à jour sa mémoire         | Écriture     |
| `add_branch_note`        | Ajouter une note                 | Écriture     |
| `add_branch_task`        | Ajouter une tâche                | Écriture     |
| `complete_branch_task`   | Terminer une tâche               | Écriture     |
| `record_session_summary` | Enregistrer un résumé de session | Écriture     |
| `prepare_branch_resume`  | Préparer la reprise du travail   | Lecture      |

Je séparerais les opérations Git des opérations de mémoire.

Par exemple, je ne donnerais pas à `update_branch_context` le pouvoir d'exécuter un `git checkout` ou un `git merge`.

Le serveur MCP doit être un gestionnaire de contexte, pas un outil de manipulation incontrôlée des dépôts.

## 6.3. Les ressources MCP

En complément des outils, j'exposerais des ressources en lecture :

```
gitmemory://projects
gitmemory://projects/{project_id}
gitmemory://projects/{project_id}/branches
gitmemory://branches/{branch_id}
gitmemory://branches/{branch_id}/history
gitmemory://branches/{branch_id}/sessions
```

Cela permet aux agents de consulter le contexte sans forcément exécuter une opération de modification.

## 6.4. Exemple d'utilisation réelle

Tu demandes à ton agent :

> Je vais reprendre le développement du système de paiements partiels.

L'agent appelle :

```
prepare_branch_resume
```

Il reçoit une réponse structurée de cette nature :

```
{
  "project": "SmileStock",
  "branch": "feature/payment-integration",
  "objective": "Gérer les paiements partiels",
  "status": "paused",
  "last_session": {
    "summary": "Le formulaire de versement a été créé.",
    "unfinished_work": [
      "Valider le montant versé",
      "Calculer le solde restant",
      "Ajouter les tests"
    ]
  },
  "next_action": "Implémenter la validation du montant."
}
```

L'agent peut ensuite reprendre le développement.

Il peut aussi, à la fin de son travail, appeler `record_session_summary` pour actualiser la mémoire.

Une précaution importante : un agent ne doit pas être autorisé à modifier librement les objectifs ou à déclarer une tâche terminée sans preuve ou validation lorsque cette information est importante.

# 7. Modèle de données : structure SQLite

Je propose de commencer avec les tables suivantes.

## 7.1. Vue d'ensemble des relations


erDiagram
    PROJECTS ||--o{ REPOSITORIES : contains
    PROJECTS ||--o{ BRANCHES : tracks
    REPOSITORIES ||--o{ BRANCHES : contains
    BRANCHES ||--o{ COMMITS : records
    BRANCHES ||--o{ MEMORY_VERSIONS : has
    BRANCHES ||--o{ SESSIONS : has
    BRANCHES ||--o{ TASKS : contains
    BRANCHES ||--o{ NOTES : contains
    SESSIONS ||--o{ SESSION_EVENTS : records
    PROJECTS ||--o{ EVENTS : generates
    BRANCHES ||--o{ EVENTS : generates
    PROJECTS ||--o{ AI_PROPOSALS : receives
    BRANCHES ||--o{ AI_PROPOSALS : receives

    PROJECTS {
        uuid id PK
        string name
        text description
        text root_path
        datetime created_at
    }
    REPOSITORIES {
        uuid id PK
        uuid project_id FK
        text path
        string default_branch
    }
    BRANCHES {
        uuid id PK
        uuid project_id FK
        uuid repository_id FK
        string name
        string status
        text purpose
        text description
        datetime last_activity_at
    }
    COMMITS {
        uuid id PK
        uuid branch_id FK
        string hash
        text message
        datetime committed_at
    }
    MEMORY_VERSIONS {
        uuid id PK
        uuid branch_id FK
        integer version
        text content
        string source
        datetime created_at
    }
    SESSIONS {
        uuid id PK
        uuid branch_id FK
        datetime started_at
        datetime ended_at
        text summary
        text next_action
    }
    TASKS {
        uuid id PK
        uuid branch_id FK
        text title
        string status
    }
    NOTES {
        uuid id PK
        uuid branch_id FK
        text content
        string source
    }
    EVENTS {
        uuid id PK
        uuid project_id FK
        uuid branch_id FK
        string event_type
        text payload
        datetime created_at
    }
    SESSION_EVENTS {
        uuid id PK
        uuid session_id FK
        string event_type
        text payload
    }
    AI_PROPOSALS {
        uuid id PK
        uuid project_id FK
        uuid branch_id FK
        string status
        text proposed_content
        text reason
    }


## 7.2. Quelques décisions importantes

Pourquoi séparer Project et Repository ?

Parce qu'un projet peut éventuellement comporter plusieurs dépôts Git.

Exemple :

```
Projet : Hubs Africa
│
├── hubs-backend/
│   └── Laravel
│
├── hubs-frontend/
│   └── Vue
│
└── hubs-mobile/
    └── Flutter
```

Tu pourrais avoir une seule fiche projet, mais trois dépôts suivis séparément.

Pour le MVP, cette possibilité peut être présente dans le modèle de données sans développer immédiatement toute la gestion multi-repository.

Pourquoi une table `memory_versions` ?

Pour conserver les différentes versions de la mémoire et pouvoir revenir à une ancienne description.

Pourquoi `ai_proposals` ?

Pour ne pas laisser l'IA écraser directement les informations existantes.

Chaque proposition possède un statut :

- `pending`
- `approved`
- `rejected`
- `superseded`

Tu peux ainsi examiner les changements proposés avant leur application.

## 7.3. Recherche dans la mémoire

Je recommande SQLite FTS5.

Tu pourrais rechercher :

- « Le système de notifications »
- « Le problème des paiements partiels »
- « La validation des formulaires »
- « La fonctionnalité commencée la semaine dernière »

La recherche devra porter sur les projets, les branches, les notes, les sessions et les résumés.

Pour le MVP, une recherche textuelle indexée est préférable à une infrastructure vectorielle avec embeddings. On pourra ajouter la recherche sémantique plus tard.

# 8. Cahier des charges fonctionnel du MVP

Voici le périmètre fonctionnel que je retiendrais pour la première version exploitable.

## Module 1 — Gestion des projets

Indispensable

L'utilisateur doit pouvoir :

- Ajouter un projet en sélectionnant son dossier local.
- Détecter automatiquement si le dossier est un dépôt Git.
- Enregistrer plusieurs projets.
- Modifier les informations d'un projet.
- Activer ou désactiver le suivi.
- Consulter ses dernières activités.

Règles métier :

- Un même chemin de dépôt ne doit pas être enregistré deux fois.
- Un dépôt supprimé ou déplacé doit être signalé comme inaccessible.
- Git Memory ne doit jamais déplacer ou modifier les fichiers du projet lors de son enregistrement.

## Module 2 — Gestion des branches

Indispensable

Fonctionnalités :

- Découverte automatique des branches.
- Enregistrement de la branche active.
- Détection des changements de branche.
- Affichage de la date de création lorsque Git permet de l'établir.
- Affichage du dernier commit.
- Affichage des branches fusionnées.
- Filtrage par statut.
- Recherche par nom.

La fiche d'une branche doit permettre de consulter son objectif, sa description, son historique, ses tâches et ses notes.

## Module 3 — Mémoire contextuelle

Indispensable

Fonctionnalités :

- Définir manuellement l'objectif d'une branche.
- Ajouter une description.
- Ajouter des notes.
- Enregistrer les décisions techniques.
- Ajouter des tâches.
- Conserver les résumés successifs.
- Identifier la prochaine action.

Il faut absolument permettre la saisie manuelle. Une mémoire qui dépend entièrement d'une IA n'est pas une mémoire fiable.

## Module 4 — Automatisation Git

Indispensable

Le système doit :

- Détecter les événements Git.
- Identifier les branches concernées.
- Enregistrer les commits.
- Actualiser les dates d'activité.
- Repérer les branches inactives.
- Éviter les événements en double.
- Continuer à fonctionner même si aucun agent IA n'est connecté.

Pour la détection des branches, le système devra également gérer les changements effectués hors de Git Memory.

## Module 5 — Intégration IA

Indispensable

Fonctionnalités :

- Générer une description initiale.
- Analyser les changements depuis le dernier résumé.
- Proposer une mise à jour de la mémoire.
- Résumer une session.
- Identifier les tâches potentiellement restantes.
- Préparer la reprise d'une branche.

Pour limiter les coûts, je privilégierais un système où les agents de codage apportent eux-mêmes les informations qu'ils connaissent, via MCP.

L'application ne doit pas obligatoirement appeler une API OpenAI, Anthropic ou Google pour chaque commit.

## Module 6 — Serveur MCP

Indispensable

Le serveur doit :

- Être activable et désactivable.
- Exposer les outils de lecture et d'écriture.
- Exposer les ressources de mémoire.
- Fournir une configuration de connexion.
- Identifier les appels effectués par les agents.
- Respecter les autorisations.
- Enregistrer les modifications apportées à la mémoire.

Je veux que la configuration d'un nouvel agent soit aussi simple que possible : l'utilisateur doit pouvoir copier sa configuration MCP depuis l'application.

## Module 7 — Reprise du travail

Indispensable

L'utilisateur doit pouvoir :

1. Sélectionner un projet.
2. Sélectionner une branche.
3. Consulter son dernier contexte.
4. Consulter les tâches restantes.
5. Copier ou transmettre ce contexte à un agent.
6. Enregistrer un nouveau résumé de session.

Le MVP ne doit pas encore tenter de piloter tous les agents directement depuis une interface unique. L'intégration MCP suffit pour commencer.

## Module 8 — Tableau de bord

Indispensable

Je vois un tableau de bord avec les informations suivantes :

- Nombre de projets suivis.
- Branches en cours.
- Branches en pause.
- Branches inactives.
- Dernières activités.
- Dernières sessions.
- Propositions IA en attente de validation.

# 9. Maquette fonctionnelle de l'interface

Voici comment j'organiserais l'interface principale.

Git Memory

Service actif

Rechercher un projet, une branche...

Projets

# 12

Branches actives

# 8

En pause

# 5

À reprendre

# 3

Projets récents

SmileStock

En cours

feature/payment-integration

Il y a 20 min

Hubs Africa

En pause

fix/upload-validation

Hier

CARICS

En cours

feature/news-module

Il y a 3 jours

À reprendre

SmileStock — Paiements partiels

Dernière étape : terminer la validation du montant versé.

En pause

Accueil

Projets

Branches

Historique

Paramètres

Maquette conceptuelle du tableau de bord. Les données affichées sont fictives.

Je prévoirais cinq sections principales :

1. Accueil : vue globale de l'activité.
2. Projets : liste et détails des projets.
3. Branches : toutes les branches et leur mémoire.
4. Historique : sessions, événements et décisions.
5. Paramètres : Git, MCP, surveillance et IA.

La recherche globale doit être accessible depuis toutes les pages.

# 10. Automatisation hybride : règles de validation

Je définirais trois niveaux d'automatisation.

| Opération                      | Comportement                       |
| ------------------------------ | ---------------------------------- |
| Détecter une branche           | Automatique                        |
| Enregistrer un commit          | Automatique                        |
| Actualiser la date d'activité  | Automatique                        |
| Générer une description        | Proposition IA                     |
| Ajouter une décision technique | Proposition IA                     |
| Marquer une tâche terminée     | Proposition IA                     |
| Modifier l'objectif principal  | Validation humaine                 |
| Supprimer une mémoire          | Validation humaine                 |
| Supprimer une branche Git      | Jamais sans confirmation explicite |

### Exemple du fonctionnement

Tu crées :

```
git switch -c feature/client-import
```

Git Memory détecte la branche.

Comme il ne connaît pas encore son objectif, il crée une fiche :

Nouvelle branche détectée

À documenter

`feature/client-import`

Projet : SmileStock

Que souhaites-tu faire sur cette branche ?

Tu peux laisser ton agent de codage compléter ces informations ultérieurement.

Exemple : développer l'importation des clients depuis un fichier Excel.

Proposition IA possible

Si ton agent connaît déjà l'objectif, il peut directement appeler `register_branch` ou `update_branch_context`.

Cela évite de te poser constamment des questions.

# 11. Sécurité et confidentialité

Puisque tes dépôts peuvent contenir du code professionnel ou des informations sensibles, la sécurité doit être prévue dès le départ.

Je recommande les règles suivantes :

Stockage

- SQLite stocké dans le répertoire de données de l'application.
- Aucun envoi automatique des dépôts vers Internet.
- Les secrets et clés API ne doivent jamais être enregistrés dans les résumés.
- Les chemins des projets restent locaux.

MCP

- STDIO réservé aux processus locaux autorisés.
- HTTP limité à `127.0.0.1` par défaut.
- Authentification par jeton pour les connexions HTTP.
- Pas d'accès arbitraire au système de fichiers via les outils MCP.
- Liste blanche des dépôts autorisés.

Intelligence artificielle

- Ne pas transmettre automatiquement le contenu intégral des fichiers.
- Privilégier les métadonnées Git, les messages de commits et les différences pertinentes.
- Demander confirmation avant tout envoi de code à un fournisseur externe.
- Pouvoir fonctionner sans fournisseur IA.

Sauvegarde

Prévoir une exportation et une restauration de la base SQLite, avec les fichiers de mémoire associés.

La suppression d'un projet de Git Memory ne doit jamais supprimer son dépôt Git.

# 12. Plan de développement

Je découperais le développement en six phases.

1. Phase 1 — Fondations

   Priorité 1
   - Initialisation Laravel.
   - Configuration SQLite.
   - Gestion des projets.
   - Intégration Git CLI.
   - Détection des branches.
   - Tableau de bord initial.
   Résultat : tu peux déjà enregistrer tes projets et suivre leurs branches.
2. Phase 2 — Mémoire de développement
   - Fiches de branches.
   - Objectifs et descriptions.
   - Notes et tâches.
   - Historique des mémoires.
   - Historique des commits.
   - Gestion des statuts.
   Résultat : tu ne perds plus le pourquoi de tes branches.
3. Phase 3 — Surveillance automatique
   - Git Hooks.
   - Filesystem watcher.
   - Collecteur d'événements.
   - Détection des branches inactives.
   - Détection des fusions.
   - Gestion des sessions.
   Résultat : Git Memory suit tes activités sans intervention permanente.
4. Phase 4 — MCP
   - Serveur MCP Laravel.
   - Transport STDIO.
   - Transport HTTP.
   - Outils et ressources.
   - Configuration des agents.
   - Permissions et journalisation.
   Résultat : tes agents peuvent consulter et enrichir ta mémoire.
5. Phase 5 — Intelligence artificielle
   - Génération des descriptions.
   - Analyse des différences.
   - Propositions de mise à jour.
   - Résumés de sessions.
   - Préparation de reprise.
   - Validation des propositions.
   Résultat : la documentation de tes développements devient largement automatique.
6. Phase 6 — Distribution
   - Packaging NativePHP Desktop.
   - Interface Web locale.
   - Démarrage automatique du service.
   - Configuration multi-agents.
   - Exportation et restauration.
   - Tests de compatibilité Windows, Linux et macOS.
   Résultat : une application réellement utilisable au quotidien.

# 13. Critères d'acceptation du MVP

Pour éviter de construire beaucoup de fonctionnalités sans résoudre ton problème initial, voici les tests qui devront être réussis.

| Scénario                               | Résultat attendu                 |
| -------------------------------------- | -------------------------------- |
| Ajouter un dépôt Laravel               | Projet enregistré                |
| Créer une branche dans le terminal     | Branche détectée                 |
| Changer de branche dans VS Code        | Changement détecté               |
| Créer un commit                        | Activité enregistrée             |
| Revenir après 15 jours                 | Ancien contexte disponible       |
| Modifier la description via MCP        | Nouvelle version historisée      |
| Reprendre une branche avec Codex       | Contexte transmis correctement   |
| Reprendre une branche avec Claude Code | Même contexte disponible         |
| Fermer l'interface Desktop             | Les données restent intactes     |
| Ouvrir l'interface Web                 | Même mémoire accessible          |
| Déconnecter Internet                   | Les fonctions locales continuent |

Le MVP sera réussi si tu peux passer d'un projet Laravel à un projet Flutter, puis revenir trois semaines après sur une ancienne branche et retrouver immédiatement ton contexte de travail.

# 14. Ce que je ne développerais pas dans le MVP

Pour garder le produit raisonnable, je reporterais :

- Synchronisation cloud entre plusieurs ordinateurs.
- Collaboration entre plusieurs développeurs.
- Gestion des Pull Requests et Merge Requests.
- Intégration directe à GitHub et GitLab.
- Éditeur de code intégré.
- Gestion de tickets comparable à Jira.
- Modèle IA local intégré.
- Recherche vectorielle avancée.
- Exécution autonome de tâches de développement.

Ces fonctionnalités pourront venir après validation du concept.

# 15. Quelques décisions techniques supplémentaires

Je voudrais attirer ton attention sur quatre points avant de passer à l'implémentation.

1\. Le service local doit être indépendant de NativePHP.

Je recommande un cœur Laravel accessible par HTTP local, que NativePHP encapsule pour l'expérience Desktop. Le serveur MCP STDIO doit pouvoir fonctionner comme un processus distinct. Cela rendra le système plus facile à tester et à faire évoluer.

2\. Les Git Hooks ne doivent pas être l'unique source de vérité.

Git Memory doit pouvoir reconstruire son état en relisant les références et l'historique du dépôt. C'est indispensable si l'application a été fermée pendant plusieurs jours.

3\. L'agent doit être la source du contexte fonctionnel, Git la source du contexte technique.

C'est une distinction fondamentale :

- Git sait ce qui a été modifié.
- L'agent sait ce qui lui a été demandé.
- Le développeur reste la référence pour les décisions et l'état réel du travail.

4\. Il faut prévoir plusieurs worktrees.

Un même dépôt peut être utilisé dans plusieurs worktrees. Chaque dossier de travail peut avoir sa propre branche active. Il faudra donc identifier les espaces de travail, et ne pas considérer qu'un dépôt correspond toujours à une seule branche active.

# 16. Ma recommandation finale : commencer par un noyau très solide

Je vois Git Memory comme un produit qui pourrait évoluer au-delà de ton besoin personnel.

Il pourrait devenir un outil de mémoire de développement pour les développeurs qui utilisent plusieurs agents IA.

Mais je commencerais par résoudre un seul problème :

« Quand je reviens sur une branche, je veux savoir exactement pourquoi je l'ai créée et où j'en étais. »

C'est cette promesse qui doit guider les choix techniques.

## Dernière validation avant de rédiger le plan d'implémentation

Il me reste trois décisions structurantes à confirmer.

1\. Comment souhaites-tu connecter les agents ?

MCP uniquement : les agents se connectent directement au serveur Git Memory.

MCP + API REST : MCP pour les agents, API pour les intégrations futures.

2\. Comment surveiller les dépôts ?

Git Hooks uniquement.

Filesystem watcher uniquement.

Les deux, avec synchronisation périodique de secours.

3\. Quelle technologie Desktop souhaites-tu privilégier ?

NativePHP Desktop : Laravel au cœur de l'application.

Tauri : interface Web et service local séparé.

Je préfère comparer les deux avant de décider.

Valider l'architecture

Mon choix personnel serait MCP + API REST, surveillance hybride et NativePHP Desktop. Cela donne une base Laravel cohérente, sans enfermer le projet dans une seule interface ou un seul agent.