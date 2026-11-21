# Dépannage Desktop — Git Memory (Windows)

## 1. Utiliser le panneau de diagnostic intégré

Ouvrez **Paramètres & Diagnostic** dans la barre latérale :
- Vérifiez en un coup d'œil l'état réel de **PHP**, **SQLite (WAL + FTS5)**, **Git**, **Node.js**, **Watcher**, **MCP**, **Base de données** et **Stockage**.
- Cliquez sur **Copier le rapport (sans secrets)** pour partager un diagnostic propre sans exposer aucun token.

## 2. Git est signalé « absent »

- Installez Git pour Windows (`C:\Program Files\Git\cmd\git.exe`) puis redémarrez Git Memory.
- Si Git est installé dans un dossier personnalisé, définissez `GIT_MEMORY_GIT_BINARY` vers le chemin absolu de `git.exe`.

## 3. Node.js est signalé « mode dégradé »

- Ce n'est pas bloquant : les Git Hooks, la synchronisation périodique et le bouton **Synchroniser** fonctionnent normalement.
- Pour activer la détection filesystem temps réel, installez Node.js LTS puis redémarrez Git Memory.

## 4. Base SQLite verrouillée (`database is locked`)

- Git Memory active `PRAGMA journal_mode=WAL` et `busy_timeout=5000`.
- Si une erreur persiste après un arrêt brutal de Windows, fermez complètement Git Memory, vérifiez dans le Gestionnaire des tâches qu'aucun processus `php.exe` ou `node.exe` résiduel de l'application ne tourne, puis relancez Git Memory (qui nettoie automatiquement les fichiers PID obsolètes).

## 5. Échec de mise à jour automatique

- Les erreurs de mise à jour ne bloquent jamais l'application (hors-ligne inclus).
- L'erreur détaillée apparaît dans **Paramètres → Mises à jour de l'application**.
- Vous pouvez toujours installer manuellement la dernière version via `GitMemory-Setup.exe` sans perte de données.

## 6. Journaux applicatifs

Les journaux Laravel se trouvent dans `%APPDATA%\Git Memory\storage\logs\laravel.log` (mode Desktop) ou `storage/logs/laravel.log` (mode Web local).
