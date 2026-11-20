# Architecture — Lot 08 : User Interface, Livewire 4 & NativePHP Desktop

## 1. Principes architecturaux

L'interface utilisateur de Git Memory est une **couche de présentation et d'interaction** construite avec **Livewire 4** et **Tailwind CSS 4** (sans framework SPA parallèle).

```text
Navigateur local / Fenêtre NativePHP Desktop
        │
        ▼
Routes Web protégées (api.local + auth:web + CSRF)
        │
        ▼
Composants Livewire 4 class-based (app/Livewire/*)
        │
        ▼
Actions & Services Applicatifs (Lots 01–07)
        │
        ▼
Domaine & SQLite (WAL + FTS5)
```

Aucun composant Livewire ne réimplémente de règle métier :
- Découverte et synchronisation Git → `ProjectDiscoveryService`, `RepositorySyncService`.
- Mémoire versionnée → `BranchMemoryService`, `MemoryVersionService`, `CreateBranchMemory`, `UpdateBranchMemory` (avec contrôle optimiste `expectedVersion`).
- Tâches et notes → `CreateBranchTask`, `UpdateBranchTask`, `AddBranchNote`, `UpdateBranchNote`.
- Sessions → `StartSession`, `PauseSession`, `ResumeSession`, `CompleteSession`, `SessionDurationService`, `SessionSummaryService`, `PrepareBranchResume`.
- Propositions IA → `ApproveAiProposal`, `RejectAiProposal`, `ApplyAiProposal`, `ExpireAiProposals`, `ProposalTargetInspector`.
- Recherche → `MemorySearchService` (SQLite FTS5).

---

## 2. Organisation des pages et composants

- **Layouts** : `resources/views/layouts/app.blade.php` (sidebar persistante responsive, topbar avec indicateur de session active, sélecteur clair/sombre persisté dans `localStorage`, notifications toast) et `resources/views/layouts/guest.blade.php`.
- **Composants Blade réutilisables** (`resources/views/components/ui/`) : `page-header`, `stat-card`, `status-badge`, `empty-state`, `toast-region`.
- **Pages Livewire 4** (`app/Livewire/*`) :
  - `Dashboard\DashboardIndex` (`/`)
  - `Projects\ProjectIndex` (`/projects`), `Projects\ProjectShow` (`/projects/{project}`)
  - `Repositories\RepositoryIndex` (`/repositories`)
  - `Worktrees\WorktreeIndex` (`/worktrees`)
  - `Branches\BranchIndex` (`/branches`), `Branches\BranchShow` (`/branches/{branch}`)
  - `Tasks\TaskIndex` (`/tasks`), `Notes\NoteIndex` (`/notes`)
  - `Sessions\SessionIndex` (`/sessions`), `Sessions\SessionShow` (`/sessions/{session}`)
  - `History\HistoryIndex` (`/history`)
  - `Proposals\ProposalIndex` (`/proposals`), `Proposals\ProposalShow` (`/proposals/{proposal}`)
  - `Agents\AgentIndex` (`/agents`)
  - `Search\SearchIndex` (`/search`)
  - `Settings\SettingsIndex` (`/settings`)

---

## 3. Authentification humaine et sécurité

- **Loopback + Session Web** : toutes les routes Web passent par `api.local` (restriction locale) et `auth` (guard `web` avec protection CSRF).
- **Setup initial** : au premier démarrage (table `users` vide), `/login` propose la création du compte développeur local (`/setup`). Dès qu'un compte existe, seul `/login` est actif.
- **Validation des propositions IA** : le trait `App\Livewire\Concerns\InteractsWithHumanActor` impose `Auth::guard('web')->user()` côté serveur et génère `ProposalActor::human('web-user:'.$user->id)`. Aucune identité d'approbateur n'est jamais acceptée depuis le navigateur.
- **Confidentialité locale** : `DisplayPathFormatter` masque le préfixe utilisateur (`~/...`), et la page Paramètres ne révèle jamais de token Sanctum ni de secret MCP.

---

## 4. Intégration NativePHP Desktop

- Package : `nativephp/desktop` (compatible Laravel 13 et PHP 8.4).
- Provider dédié : `App\Providers\NativeAppServiceProvider` ouvrant la fenêtre principale sur la route `dashboard`, exposant le menu Desktop (Dashboard, Projets, Sessions, Propositions, Recherche, Paramètres) et partageant 100 % des routes Livewire et de la base SQLite locale.
- Aucun processus watcher orphelin n'est lancé par l'interface Web/Desktop : la synchronisation reste orchestrée par les hooks Git et les services applicatifs du Lot 03.

---

## 5. Performance

- Eager loading systématique (`with`, `withCount`) sur toutes les pages.
- Pagination native Livewire (`WithPagination`) sur projets, repositories, worktrees, branches, tâches, notes, sessions, historique, propositions et activités agents.
- Recherche plein texte déléguée à SQLite FTS5 (`MemorySearchService`).
