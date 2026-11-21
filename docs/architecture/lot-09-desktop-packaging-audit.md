# Audit technique — Lot 09 : NativePHP Desktop Packaging, Runtime & Distribution

> **Statut** : Phase 1 (Audit & Conception) — Aucune modification de code applicatif avant validation.

---

## 1. État actuel (Audit factuel)

### 1.1. NativePHP Desktop installé
- **Package** : `nativephp/desktop v2.5.0` (compatible Laravel 13.43 et PHP 8.4.23).
- **Commandes Artisan disponibles** : `native:install`, `native:run`, `native:build`, `native:publish`, `native:reset`, `native:migrate`, `native:migrate:fresh`, `native:db:wipe`, `native:seed`, `native:debug`.
- **Fichiers déjà présents** :
  - `config/nativephp.php` (`app_id: com.gitmemory.desktop`, `version: 1.0.0`, `provider: NativeAppServiceProvider::class`, nettoyage des secrets `*_SECRET`, `*_TOKEN`, `GIT_MEMORY_MCP_TOKEN`).
  - `app/Providers/NativeAppServiceProvider.php` (fenêtre principale `1360×860`, menu natif Navigation/Edit/View/Window, `phpIni()` avec `memory_limit=512M` et `max_execution_time=60`).
- **Non encore exécuté** : `php artisan native:install` (initialisation du projet Electron) et `php artisan native:build win x64` (packaging Windows NSIS).

### 1.2. Mécanismes réels de `nativephp/desktop v2.5.0` (vérifiés dans le code source)
- **Stockage (`NativeServiceProvider::rewriteStoragePath`)** : lorsque `NATIVEPHP_RUNNING=true` et `APP_DEBUG=false`, NativePHP redirige automatiquement `storage_path()` vers `NATIVEPHP_STORAGE_PATH` (sous Windows : `%APPDATA%\Git Memory\storage`), hors du répertoire d'installation.
- **SQLite (`NativeServiceProvider::rewriteDatabase`)** : crée une connexion `nativephp` pointant vers `NATIVEPHP_DATABASE_PATH` (`%APPDATA%\Git Memory\database\database.sqlite`), la définit comme connexion par défaut, bascule `session.driver` en `file` et `queue.default` en `database`, et exécute `PRAGMA journal_mode=WAL;` + `PRAGMA busy_timeout=5000;`.
- **Queue workers (`NativeServiceProvider::fireUpQueueWorkers`)** : démarre automatiquement les workers déclarés dans `config('nativephp.queue_workers')`.
- **Sécurité Electron (`PreventRegularBrowserAccess`)** : lorsque `NATIVEPHP_RUNNING=true`, NativePHP ajoute ce middleware global pour empêcher l'accès par un navigateur externe au serveur interne Electron.
- **Désinstallation NSIS** : `NATIVEPHP_NSIS_DELETE_APP_DATA` est piloté par `config('nativephp.nsis.delete_app_data_on_uninstall')` (à verrouiller explicitement à `false` pour préserver les données utilisateur).

---

## 2. Matrice des dépendances externes

| Dépendance | Rôle | Embarquée par `native:build` ? | Résolution cible | Comportement si absente |
|---|---|---|---|---|
| **PHP 8.4** | Runtime Laravel | **Oui** (téléchargé depuis R2 par NativePHP) | `PHP_BINARY` / `NATIVEPHP_PHP_BINARY_PATH` | Critique (impossible sans runtime) |
| **Electron** | Fenêtre Desktop & IPC | **Oui** (`electron-builder` NSIS `.exe`) | Binaire packagé | Critique |
| **SQLite + WAL + FTS5** | Stockage & recherche | **Oui** (extension PDO SQLite du PHP embarqué) | `NATIVEPHP_DATABASE_PATH` | Critique — diagnostic + erreur explicite |
| **Composer** | Dépendances PHP | **Build uniquement** (`pruneVendorDirectory`) | Non requis à l'exécution | Non applicable |
| **Git** | Opérations dépôts | **Non** (prérequis Windows externe) | 1. Config/préférence perso → 2. `where git` → 3. Chemins standards Windows (`Program Files\Git\cmd\git.exe`, `%LOCALAPPDATA%\Programs\Git\cmd\git.exe`) | Dégradation contrôlée : UI démarre, bannière + diagnostic explicite avec action corrective |
| **Node.js** | Watcher FS temps réel | **Non** (par défaut) | 1. Config perso → 2. `where node` → 3. Chemins standards Windows (`Program Files\nodejs\node.exe`) | **Dégradation gracieuse** : le watcher est désactivé proprement ; les Git Hooks, la sync périodique et la sync manuelle restent 100 % fonctionnels |
| **MCP** | Agents IA externes | **Oui** (code Laravel embarqué) | STDIO via PHP embarqué + `artisan mcp:start git-memory` (avec `NATIVEPHP_DATABASE_PATH`) ; HTTP sur serveur local dédié si souhaité | Non bloquant au démarrage |

> **Décision proposée pour Node.js** : utiliser Node.js déjà présent sur la machine avec détection multi-chemins Windows + **dégradation gracieuse** s'il est absent, plutôt que d'alourdir l'installateur de +70 Mo avec un binaire `node.exe` dupliqué. L'état réel est affiché dans le panneau de diagnostic.

---

## 3. Audit des composants : déjà compatibles vs à adapter

### Déjà compatibles
- Couches `Domain`, `Application`, Livewire 4, Tailwind CSS 4 (assets pré-compilés dans `public/build/`).
- `ProcessLifecycleService` : suit les PID dans `storage_path('app/git-memory/pids')`, vérifie l'état via `tasklist` sur Windows, privilégie l'arrêt gracieux (`taskkill /PID ... /T`) avec repli forcé uniquement après timeout, et nettoie les PID orphelins (`cleanupStaleProcesses()`).
- SQLite WAL + `busy_timeout=5000` + FTS5 + 23 migrations idempotentes.
- Authentification humaine locale (`LocalAuthController`, guard `web`, CSRF) et garanties Lot 07 (`ProposalActor::isHuman()`).

### Adaptations nécessaires (Lot 09)
1. **Runtime Desktop centralisé (`app/Infrastructure/Desktop/`)** :
   - `DesktopEnvironment` : résout de manière uniforme le mode (Web vs NativePHP Desktop), les répertoires de données/logs/cache/DB et les chemins standards Windows.
   - `DesktopDependencyChecker` : sonde réellement PHP, SQLite (+ FTS5), Git (version + chemin résolu), Node.js (version + chemin résolu), Watcher, MCP et stockage disque disponible.
   - `DesktopProcessManager` & `DesktopRuntimeManager` : orchestrent démarrage contrôlé (nettoyage PID orphelins, vérification répertoires/SQLite, migrations sûres, détection dépendances), surveillance sans doublons et arrêt propre des processus enfants à la fermeture.
2. **Résolution des binaires Git & Node.js** :
   - Enrichir `GitMemoryServiceProvider` (ou un `BinaryPathResolver`) pour résoudre automatiquement `git.exe` et `node.exe` même lorsque le `PATH` Windows n'est pas hérité par Electron.
3. **Git Hooks en environnement packagé** :
   - `GitHookInstaller` doit propager `NATIVEPHP_DATABASE_PATH` / `NATIVEPHP_STORAGE_PATH` si `NATIVEPHP_RUNNING=true` afin que les hooks exécutés depuis un terminal externe écrivent dans la base SQLite utilisateur (`%APPDATA%\Git Memory\...`).
4. **Configuration NativePHP (`config/nativephp.php`)** :
   - Verrouiller `'nsis' => ['delete_app_data_on_uninstall' => false]`.
   - Déclarer `'queue_workers'` pour traiter `ProcessGitEventJob` en arrière-plan.
   - Ajouter une icône applicative dédiée (`public/icon.png`) et métadonnées éditeur/version propres.
5. **Diagnostic Desktop dans Paramètres** :
   - Enrichir `SettingsIndex` avec une section **Diagnostic Desktop** basée sur `DesktopDependencyChecker` (Application, NativePHP, PHP, SQLite/FTS5, Git, Node.js, Watcher, MCP, Base de données, Espace disque) + bouton **Copier le rapport de diagnostic (sans secrets)**.

---

## 4. Cycle de vie cible (Démarrage & Arrêt)

### Démarrage
1. `NativeAppServiceProvider::boot()` appelle `DesktopRuntimeManager::boot()`.
2. Nettoyage des PID obsolètes (`ProcessLifecycleService::cleanupStaleProcesses()`).
3. Vérification des répertoires de stockage utilisateur et accessibilité SQLite.
4. Exécution contrôlée des migrations si en attente (sans jamais réinitialiser ni effacer les données).
5. Diagnostic non bloquant des dépendances (Git, Node.js).
6. Ouverture de la fenêtre principale + menu natif.

### Arrêt propre
1. Écoute des événements NativePHP de fermeture (`ApplicationWillQuit` / `WindowClosed` de la fenêtre principale).
2. `DesktopRuntimeManager::shutdown()` arrête proprement le watcher et les processus enregistrés via `ProcessLifecycleService::stopService()` (arrêt gracieux d'abord, jamais `taskkill /F` en première intention), puis ferme proprement les connexions DB (`DB::disconnect()`).

---

## 5. Stratégie de stockage & mises à jour

| Catégorie | Mode Web local | Mode NativePHP Desktop (Windows) |
|---|---|---|
| Ressources app (code, `public/build`) | Dossier du projet | `%LOCALAPPDATA%\Programs\Git Memory\resources\app` (lecture seule) |
| Base SQLite + WAL/SHM | `database/database.sqlite` | `%APPDATA%\Git Memory\database\database.sqlite` |
| Logs, sessions, cache, PIDs | `storage/` | `%APPDATA%\Git Memory\storage\` |
| Fichiers temporaires | `sys_get_temp_dir()` | `%TEMP%` |

Lors d'une mise à jour ou réinstallation : seul le répertoire applicatif est remplacé ; `%APPDATA%\Git Memory\` est intact (`delete_app_data_on_uninstall = false`) et les nouvelles migrations s'appliquent de manière incrémentale.

---

## 6. Risques identifiés & mitigations

1. **Téléchargement des binaires PHP/Electron lors de `native:build`** : nécessite un accès réseau stable et ~300–500 Mo d'espace disque ; peut prendre plusieurs minutes au premier build.
2. **Signature de code Windows (SmartScreen)** : sans certificat Azure Trusted Signing / EV, Windows SmartScreen affiche un avertissement « Éditeur inconnu » sur l'installateur non signé (à documenter honnêtement dans `installation-windows.md`).
3. **Middleware `PreventRegularBrowserAccess` vs MCP HTTP** : dans l'app packagée NativePHP, le serveur interne bloque les requêtes externes sans secret IPC ; en Desktop packagé, le transport **MCP STDIO** (pointant vers le PHP embarqué + `NATIVEPHP_DATABASE_PATH`) est la voie recommandée et fiable.
4. **Machine Windows indépendante** : cette session s'exécute sur la machine de développement ; le test d'installation sur une seconde machine vierge devra être validé manuellement selon la checklist fournie (nous ne prétendrons jamais avoir exécuté un test sur une machine tierce si ce n'est pas le cas).

---

## 7. Plan d'implémentation & de tests (Phase 2+)

1. **Runtime Desktop & Résolution dépendances** : `DesktopEnvironment`, `BinaryPathResolver`, `DesktopDependencyChecker`, `DesktopProcessManager`, `DesktopRuntimeManager` + câblage dans `NativeAppServiceProvider` et `GitHookInstaller`.
2. **Diagnostic dans Paramètres** : panneau Diagnostic réel + génération d'un rapport copiable sans secrets.
3. **Tests Pest automatisés** : résolution chemins/binaires, démarrage/arrêt runtime, prévention doublons, récupération PID orphelins, persistance SQLite, rapport diagnostic sans secrets, non-régression Lots 01–08.
4. **Packaging Windows** : génération d'une icône `public/icon.png`, `npm run build`, `php artisan native:install`, `php artisan native:build win x64`, structuration `releases/v1.0.0/` (`checksums.txt`, `release-notes.md`).
5. **Documentation** : `docs/architecture/lot-09-desktop-packaging.md`, `docs/guides/installation-windows.md`, `docs/guides/desktop-troubleshooting.md`.
6. **Vérifications finales** : `migrate:fresh --env=testing`, `php artisan test`, `composer run types:check`, `vendor/bin/pint --test`, `npm run build`.
