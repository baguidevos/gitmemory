# Guide d'installation Windows — Git Memory Desktop

## 1. Prérequis sur la machine Windows

- **Windows 10 ou Windows 11 (64 bits, x64)**.
- **Aucune installation requise** pour PHP, Composer, Laravel ou un serveur Web : tout est embarqué dans l'application.
- **Git pour Windows** (requis pour les opérations sur vos dépôts) : [git-scm.com/download/win](https://git-scm.com/download/win). Git Memory détecte automatiquement `git.exe` même s'il n'est pas dans le `PATH` système.
- **Node.js** (optionnel) : active le watcher filesystem temps réel. Sans Node.js, Git Memory fonctionne normalement via les Git Hooks, la synchronisation périodique et la synchronisation manuelle.

## 2. Installation

1. Téléchargez l'installateur `GitMemory-Setup.exe` depuis le dossier de release (`releases/v1.0.0/`).
2. Vérifiez l'empreinte SHA-256 à l'aide de `checksums.txt` :
   ```powershell
   Get-FileHash .\GitMemory-Setup.exe -Algorithm SHA256
   ```
3. Lancez `GitMemory-Setup.exe`.
   > **Note Windows SmartScreen** : si l'installateur n'est pas encore signé par un certificat EV/Azure Trusted Signing, cliquez sur *Informations complémentaires* → *Exécuter quand même*.
4. Au premier lancement de Git Memory, créez votre compte développeur local (nom, email, mot de passe).

## 3. Emplacement des données utilisateur

Vos données sont strictement séparées des fichiers d'installation :

- **Base SQLite (projets, mémoires, tâches, notes, sessions, propositions)** : `%APPDATA%\Git Memory\database\database.sqlite`
- **Journaux & cache** : `%APPDATA%\Git Memory\storage\logs\`

## 4. Mises à jour silencieuses

- Git Memory vérifie discrètement les nouvelles versions au démarrage et les télécharge en arrière-plan sans bloquer votre travail.
- Dès qu'une version est prête, un bandeau discret propose **Redémarrer maintenant** ou **Plus tard**.
- Si vous cliquez sur **Plus tard**, la mise à jour s'installe silencieusement à la fermeture normale de l'application.
- Toutes vos données (`%APPDATA%\Git Memory\`) sont conservées et les migrations SQLite s'appliquent automatiquement.

## 5. Désinstallation

La désinstallation via *Applications et fonctionnalités* Windows supprime uniquement les fichiers programme et **conserve par défaut vos données utilisateur** dans `%APPDATA%\Git Memory\` (`delete_app_data_on_uninstall = false`). Pour tout effacer définitivement, supprimez manuellement ce dossier après sauvegarde.
