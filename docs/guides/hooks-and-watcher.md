# Guide utilisateur — Git Hooks, Watcher & Synchronisation

## Prérequis
- **Git** installé et accessible dans le `PATH` (Git for Windows inclut le `/bin/sh` nécessaire aux hooks).
- **PHP 8.3+** accessible (`php`).
- **Node.js 18+** (optionnel, requis uniquement pour le filesystem watcher temps réel).

## 1. Vérifier la santé du système
```powershell
php artisan git-memory:health
```
Affiche l'état de SQLite, Git CLI, dépôts enregistrés, hooks installés, moteur watcher, file d'attente et événements en attente.

## 2. Installer les Git Hooks relais (non destructifs)
Sur tous les dépôts enregistrés :
```powershell
php artisan git-memory:hooks-install --all
```
Sur un dépôt précis (nom ou UUID) :
```powershell
php artisan git-memory:hooks-install mon-depot
```
> Les hooks déjà présents sont sauvegardés dans `<hook>.git-memory-orig` et continuent de s'exécuter normalement.

## 3. Désinstaller les Git Hooks et restaurer les hooks d'origine
```powershell
php artisan git-memory:hooks-remove --all
```
Les hooks gérés par Git Memory sont supprimés et tout hook `<hook>.git-memory-orig` est automatiquement restauré.

## 4. Démarrer le Filesystem Watcher
Surveiller tous les dépôts disponibles en continu :
```powershell
php artisan git-memory:watch
```
Effectuer un cycle de vérification unique (`--once`) :
```powershell
php artisan git-memory:watch --once
```

## 5. Lancer une synchronisation manuelle (réconciliation)
Synchroniser tous les dépôts :
```powershell
php artisan git-memory:sync --all
```
Forcer la réconciliation incluant les branches distantes connues localement (sans `git fetch`) :
```powershell
php artisan git-memory:sync mon-depot --force
```
