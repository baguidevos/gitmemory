# Guide de configuration des clients MCP (Codex, Claude Code, Cursor)

## 1. Générer un token Sanctum local (recommandé pour HTTP et STDIO sécurisé)
```powershell
php artisan git-memory:token:create claude-code --abilities=read,write
```
Pour afficher rapidement le snippet adapté à ta machine :
```powershell
php artisan git-memory:mcp:config --transport=stdio
php artisan git-memory:mcp:config --transport=http
```

## 2. Mode STDIO (recommandé en local)

### Claude Code / Cursor (`.mcp.json` ou `mcp.json`)
```json
{
  "mcpServers": {
    "git-memory": {
      "command": "php",
      "args": ["C:/chemin/vers/git_memory/artisan", "mcp:start", "git-memory"],
      "cwd": "C:/chemin/vers/git_memory",
      "env": {
        "GIT_MEMORY_MCP_AGENT_NAME": "claude-code",
        "GIT_MEMORY_MCP_STDIO_ABILITIES": "read,write"
      }
    }
  }
}
```

### Codex (`~/.codex/config.toml`)
```toml
[mcp_servers.git_memory]
command = "php"
args = ["C:/chemin/vers/git_memory/artisan", "mcp:start", "git-memory"]
cwd = "C:/chemin/vers/git_memory"

[mcp_servers.git_memory.env]
GIT_MEMORY_MCP_AGENT_NAME = "codex"
GIT_MEMORY_MCP_STDIO_ABILITIES = "read,write"
```

> Pour autoriser également `sync_repository` ou utiliser un token Sanctum en STDIO, ajouter `GIT_MEMORY_MCP_TOKEN` dans `env` (sans jamais le commiter dans un dépôt).

## 3. Mode Streamable HTTP (localhost uniquement par défaut)
Démarrer le serveur local (`php artisan serve --host=127.0.0.1 --port=8000`), puis configurer le client sur `http://127.0.0.1:8000/mcp` avec l'en-tête :
```text
Authorization: Bearer <TON_TOKEN_SANCTUM>
```

## 4. Débogage interactif avec MCP Inspector
```powershell
php artisan mcp:inspector git-memory
php artisan mcp:inspector mcp
```
