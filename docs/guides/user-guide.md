# Guide utilisateur — Git Memory

## 1. Premier démarrage et connexion

1. Lancez l'application en local (`php artisan serve` ou via NativePHP Desktop).
2. Ouvrez `http://127.0.0.1:8000`.
3. Au premier lancement, créez votre compte développeur local (nom, email, mot de passe). Cette identité authentifiée garantit que seul un humain autorisé peut valider les propositions des agents IA.

## 2. Découvrir un projet Git

1. Ouvrez **Projets** dans la barre latérale.
2. Indiquez le chemin d'un répertoire local contenant un ou plusieurs dépôts Git puis cliquez sur **Découvrir**.
3. Git Memory indexe automatiquement les repositories, worktrees et branches locales.

## 3. Explorer une branche et consulter la mémoire

1. Ouvrez **Branches** et filtrez par projet, repository ou statut.
2. Cliquez sur une branche pour accéder à sa vue centrale à onglets :
   - **Overview** : synthèse de la mémoire courante et métadonnées Git.
   - **Mémoire** : consultation et édition structurée (`Objectif`, `Description`, `État actuel`, `Travail accompli`, `Décisions techniques`, `Problèmes connus`, `Travail restant`, `Prochaine action`). Chaque enregistrement crée une nouvelle version immuable protégée par `expectedVersion`.
   - **Tâches / Notes / Commits / Événements / Sessions** : accès contextuel direct sans quitter la branche.

## 4. Préparer une reprise de travail

Sur la page d'une branche, cliquez sur **Préparer la reprise** : Git Memory assemble instantanément le contexte de reprise (mémoire, tâches ouvertes, notes et commits récents).

## 5. Gérer les tâches et les notes

- **Tâches** : consultez en mode liste ou colonnes (`pending`, `in_progress`, `completed`, `cancelled`), filtrez par priorité et mettez à jour le statut en un clic.
- **Notes** : distinguez visuellement les notes humaines (`manual`) et les notes issues d'agents (`agent`). La modification d'une note conserve sa provenance d'origine.

## 6. Piloter une session de développement

1. Démarrez une session depuis **Worktrees**, **Sessions** ou la page d'une branche (**Démarrer session**).
2. Un indicateur vert dans la barre supérieure signale la session active.
3. Depuis le détail de session, utilisez **Mettre en pause**, **Reprendre** ou **Terminer**, et renseignez le résumé structuré (synthèse, décisions, problèmes, prochaine action).

## 7. Superviser les agents et valider les propositions IA

1. **Agents & Activité** : consultez les connexions MCP actives (STDIO / Streamable HTTP) et le journal des outils appelés.
2. **Propositions IA** : filtrez par statut (`pending`, `approved`, `rejected`, `applied`, `expired`, `superseded`, `failed`).
3. Ouvrez une proposition pour comparer **État actuel vs État proposé** :
   - Vérifiez l'absence d'alerte de conflit ou d'obsolescence.
   - Cliquez sur **Approuver la proposition** (avec confirmation), puis sur **Appliquer maintenant** pour exécuter la modification métier une seule fois.
   - Ou cliquez sur **Rejeter** en indiquant un motif.

## 8. Recherche globale et historique

- **Recherche FTS5** : interroge en plein texte les mémoires, notes, tâches, projets et branches.
- **Historique Git** : affiche la chronologie paginée des événements Git filtrable par repository et par type d'événement.
