# Architecture — Lot 07 : AI Proposals & Human Approval Workflow

## 1. Principe fondamental

Un agent IA peut **proposer** des modifications structurées à la mémoire technique et aux entités métier de Git Memory, mais **seul un acteur humain autorisé** peut approuver, rejeter ou appliquer une proposition.

Invariants garantis par le domaine :

1. **Aucune mutation métier à la création** : `CreateAiProposal` enregistre uniquement un enregistrement `ai_proposals` (`status = pending`) et un événement d'audit `created`.
2. **Contenu original préservé** : le `payload` et le `context` d'une proposition ne sont jamais altérés après création.
3. **Séparation stricte humain / agent** : `ApproveAiProposal`, `RejectAiProposal` et `ApplyAiProposal` exigent `ProposalActor::isHuman() === true`. Les agents MCP ne disposent d'aucun outil d'approbation/rejet/application, et l'API REST isole ces endpoints derrière la capacité Sanctum dédiée `approve` (distincte de `write`).
4. **Application unique et atomique** : `ApplyAiProposal` effectue un verrouillage optimiste SQL (`UPDATE ai_proposals SET status = 'applied' WHERE id = ? AND status = 'approved'`) dans une transaction ; une seconde tentative renvoie `PROPOSAL_ALREADY_APPLIED` (`409`).
5. **Détection d'obsolescence et de conflit** : la cible est inspectée à la création (`expected_version` ou empreinte SHA-256 `target_state_hash`), puis re-vérifiée à l'approbation et à l'application. En cas de divergence, la proposition passe à `superseded` et renvoie `PROPOSAL_CONFLICT` (`409`).

---

## 2. Modèle de données

### Table `ai_proposals`

- Identifiant UUID (`id`), `agent_connection_id` (nullable FK vers `agent_connections`).
- `proposal_type` (enum `AiProposalType`), `title`, `description`, `status` (enum `AiProposalStatus`, défaut `pending`).
- `payload` (JSON strictement validé selon le type), `context` (JSON optionnel).
- `target_type` (`branch`, `task`, `note`, `session`), `target_id` (UUID).
- `expected_version` (entier optionnel pour les propositions sur la mémoire de branche), `target_state_hash` (SHA-256 optionnel pour `task_update`, `note_update`, `session_summary_update`).
- Traçabilité de revue et d'application : `expires_at`, `reviewed_at`, `reviewed_by`, `applied_at`, `applied_by`, `rejection_reason`, `application_error_code`, `application_error_message`.

### Table `ai_proposal_events` (append-only)

- Enregistre chaque transition (`created`, `approved`, `rejected`, `applied`, `expired`, `superseded`, `failed`) avec `actor_type` (`agent`, `human`, `system`), `actor_id`, `metadata` et `created_at`.

---

## 3. Cycle de vie des statuts

```
pending ──(humain)──▶ approved ──(humain, atomique)──▶ applied
   │                     │
   ├─(humain)──▶ rejected├──(conflit cible)──▶ superseded
   ├─(TTL)─────▶ expired └──(erreur métier)──▶ failed
   └─(conflit)─▶ superseded
```

Les états `rejected`, `applied`, `expired`, `superseded` et `failed` sont terminaux.

---

## 4. Types de propositions et contrats de payload

Validation stricte par `ProposalPayloadValidator` (rejet des clés inconnues, taille maximale configurable `git-memory.proposals.max_payload_bytes`, par défaut 65 536 octets) :

| `proposal_type` | `target_type` | Champs requis | Champs optionnels | Action métier déléguée |
|---|---|---|---|---|
| `branch_memory_update` | `branch` | au moins un champ mémoire | `objective`, `description`, `status`, `current_state`, `completed_work`, `technical_decisions`, `known_issues`, `remaining_work`, `next_action`, `change_reason` | `CreateBranchMemory` / `UpdateBranchMemory` |
| `next_action` | `branch` | `next_action` | `change_reason` | `CreateBranchMemory` / `UpdateBranchMemory` (fusionne `next_action`) |
| `task_create` | `branch` | `title` | `description`, `priority` | `CreateBranchTask` |
| `task_update` | `task` | au moins un champ | `title`, `description`, `status`, `priority` | `UpdateBranchTask` |
| `note_create` | `branch` | `content` | `title`, `type`, `session_id` | `AddBranchNote` |
| `note_update` | `note` | au moins un champ | `content`, `title`, `type` | `UpdateBranchNote` |
| `technical_decision` | `branch` | `content` | `title`, `session_id` | `AddBranchNote` (`type = technical_decision`) |
| `session_summary_update` | `session` | au moins un champ | `summary`, `problems_encountered`, `decisions_taken`, `completed_tasks`, `remaining_tasks`, `next_action` | `SessionSummaryService::updateSummary` |

### Exemple de payload JSON (`branch_memory_update`)

```json
{
  "proposal_type": "branch_memory_update",
  "title": "Mettre à jour l'état courant après refactorisation auth",
  "description": "Synthèse des décisions prises pendant la session MCP.",
  "target_type": "branch",
  "target_id": "01960000-0000-7000-8000-000000000001",
  "expected_version": 2,
  "payload": {
    "current_state": "Middleware Sanctum validé par les tests.",
    "next_action": "Ajouter les tests de concurrence sur les propositions.",
    "change_reason": "Mise à jour proposée par l'agent"
  },
  "context": {
    "commits": ["a1b2c3d"],
    "files": ["app/Http/Api/V1/Controllers/ProposalController.php"]
  }
}
```

---

## 5. Surfaces d'accès et sécurité

### API REST `/api/v1/proposals`

- `GET /api/v1/proposals`, `GET /api/v1/proposals/{proposal}` — capacité `read`.
- `POST /api/v1/proposals` — capacité `write`.
- `POST /api/v1/proposals/{proposal}/approve`, `POST /api/v1/proposals/{proposal}/reject`, `POST /api/v1/proposals/{proposal}/apply` — capacité dédiée `approve`.
- L'identité de l'approbateur est toujours dérivée côté serveur du token Sanctum authentifié (`user:<id>:token:<token_id>`), jamais du corps de la requête.

### Serveur MCP (`GitMemoryServer`)

- 4 Tools exposés aux agents : `create_proposal` (`write`), `list_proposals` (`read`), `get_proposal` (`read`), `get_proposal_status` (`read`).
- L'acteur de `create_proposal` est toujours forcé à `ProposalActor::agent($context->connection->agent_key, $context->connection->id)`.
- Aucun outil MCP ne permet d'approuver, rejeter ou appliquer une proposition.
- Option de durcissement : `GIT_MEMORY_MCP_REQUIRE_PROPOSALS=true` (`config('git-memory.mcp.require_proposals_for_durable_writes')`) bloque les écritures directes dans `update_branch_memory` et impose le passage par `create_proposal`.

### CLI locale humaine (`php artisan`)

- `git-memory:proposals:list [--status=] [--type=] [--limit=25]`
- `git-memory:proposals:show {proposal}`
- `git-memory:proposals:approve {proposal} [--apply] [--yes]`
- `git-memory:proposals:reject {proposal} [--reason=] [--yes]`
- `git-memory:proposals:apply {proposal} [--yes]`
- `git-memory:proposals:expire` (également planifiée toutes les heures dans `routes/console.php`).

---

## 6. Limites connues et suite (Lot 08)

- L'application locale étant mono-utilisateur, l'approbation humaine repose sur l'accès local (CLI Artisan ou token Sanctum disposant explicitement de la capacité `approve`).
- Les propositions ne proposent pas encore d'interface visuelle Livewire / NativePHP Desktop : elles seront intégrées dans le tableau de bord de revue humaine du Lot 08.
