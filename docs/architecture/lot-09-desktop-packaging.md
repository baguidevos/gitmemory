# Architecture — Lot 09 : NativePHP Desktop Packaging, Runtime & Distribution

## 1. Vue d'ensemble

Git Memory est distribué sous Windows via **NativePHP Desktop v2.5.0** (Electron + binaire PHP 8.4 embarqué + installateur NSIS `.exe`), tout en conservant 100 % de l'architecture modulaire `Domain / Application / Infrastructure` et de l'interface Livewire 4.

## 2. Architecture du Runtime Desktop (`app/Infrastructure/Desktop/`)

| Classe | Responsabilité |
|---|---|
| `DesktopEnvironment` | Résout le mode (`web-local` vs `desktop`), les chemins de stockage, base SQLite, logs, cache, temporaires et crée les répertoires manquants. |
| `BinaryPathResolver` | Résout `git` et `node` (config → `where` → emplacements standards Windows) sans dépendre uniquement du `PATH` hérité. |
| `DesktopDependencyChecker` | Sonde réellement Application, NativePHP, PHP, SQLite (+ WAL/FTS5), Git, Node.js, Watcher, MCP, DB et espace disque ; génère un rapport texte garanti sans secrets. |
| `DesktopProcessManager` | Encapsule `ProcessLifecycleService` pour nettoyer les PID orphelins au démarrage et arrêter proprement tous les processus enfants gérés. |
| `DesktopRuntimeManager` | Orchestre `boot()` (répertoires, PID orphelins, migrations contrôlées, diagnostic non bloquant) et `shutdown()` (arrêt gracieux des processus + `DB::disconnect()`). |
| `DesktopUpdateManager` | Pilote la stratégie de **mise à jour silencieuse non bloquante** (`AutoUpdater` : téléchargement en arrière-plan, bandeau discret de redémarrage, installation automatique à la fermeture si différée). |

## 3. Cycle de vie

- **Démarrage** (`NativeAppServiceProvider::boot`) :
  1. `DesktopRuntimeManager::boot()` : crée les répertoires, nettoie les PID orphelins, exécute `migrate --force` de façon incrémentale (jamais destructive), détecte les dépendances sans bloquer.
  2. Enregistre le menu natif Windows et ouvre la fenêtre principale (`1360×860`, mémorisation de position).
  3. Lance `DesktopUpdateManager::checkForUpdates()` en arrière-plan sans bloquer l'interface.
- **Arrêt** (`WindowClosed` sur `main` et `DesktopUpdateManager::installAndRestart`) :
  1. Arrêt gracieux (`taskkill /PID ... /T`, repli forcé uniquement après timeout) des processus enfants gérés.
  2. Fermeture propre des connexions SQLite (`DB::disconnect()`).

## 4. Stratégie de mise à jour silencieuse

Configurée dans `config/nativephp.php` :
- `updater.enabled = true`
- `updater.auto_download = true` (téléchargement silencieux dès disponibilité)
- `updater.auto_install_on_app_quit = true` (remplacement silencieux à la fermeture si l'utilisateur diffère le redémarrage)
- `nsis.delete_app_data_on_uninstall = false` (les données utilisateur dans `%APPDATA%\Git Memory\` sont toujours préservées)

Événements écoutés dans `GitMemoryServiceProvider` :
- `UpdateAvailable` → état `downloading`
- `UpdateDownloaded` → état `ready` + affichage du bandeau non bloquant `<livewire:desktop.update-banner />` (*Redémarrer maintenant* / *Plus tard*)
- `UpdateNotAvailable` → état `up_to_date`
- `AutoUpdater\Error` → log non bloquant, visible dans Paramètres

## 5. Stockage & Persistance

- **Ressources applicatives** : répertoire d'installation (`%LOCALAPPDATA%\Programs\Git Memory\`), remplacé lors des mises à jour.
- **Données utilisateur** : `%APPDATA%\Git Memory\database\database.sqlite` (WAL + `busy_timeout=5000` + FTS5) et `%APPDATA%\Git Memory\storage\` (logs, sessions, cache, PIDs).
- **Git Hooks** : `GitHookInstaller` propage `NATIVEPHP_RUNNING=true`, `NATIVEPHP_DATABASE_PATH` et `NATIVEPHP_STORAGE_PATH` lorsque le hook est installé depuis le mode Desktop.
