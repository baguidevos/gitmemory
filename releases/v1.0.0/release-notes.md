# Git Memory Desktop v1.0.0 (Windows x64)

## Contenu de la release

- **Installateur Windows NSIS (x64)** : `GitMemory-Setup.exe` (`152.4 Mo`, embarque Electron 45 + PHP 8.4 + SQLite WAL/FTS5 + Laravel 13 + Livewire 4).
- **Empreinte SHA-256** : voir `checksums.txt`.

## Prérequis sur la machine cible

- Windows 10 / 11 (64 bits).
- **Git pour Windows** (détecté automatiquement même hors `PATH`).
- **Node.js** (optionnel — active le watcher filesystem temps réel ; sans Node.js, les Git Hooks et la synchronisation périodique/manuelle assurent le suivi).

## Nouveautés majeures

- Interface complète Livewire 4 (Dashboard, Projets + explorateur de dossiers natif/local, Repositories, Worktrees, Branches, Mémoire versionnée, Tâches, Notes, Sessions, Historique Git, Propositions IA, Agents MCP, Recherche FTS5, Paramètres & Diagnostic).
- Validation humaine obligatoire des propositions IA avec diff métier et audit immuable.
- Runtime Desktop dédié (démarrage contrôlé, nettoyage des PID orphelins, arrêt gracieux sans processus orphelins).
- Stratégie de **mise à jour silencieuse non bloquante** (`auto_download` + bandeau discret de redémarrage + installation automatique à la fermeture si différée).
- Persistance garantie dans `%APPDATA%\Git Memory\` (`delete_app_data_on_uninstall = false`).
