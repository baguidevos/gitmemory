<?php

return [
    'git' => [
        'binary' => env('GIT_MEMORY_GIT_BINARY', 'git'),
        'timeout_seconds' => (int) env('GIT_MEMORY_GIT_TIMEOUT', 15),
    ],

    'discovery' => [
        'max_depth' => (int) env('GIT_MEMORY_DISCOVERY_MAX_DEPTH', 4),
        'include_remote_branches' => (bool) env('GIT_MEMORY_INCLUDE_REMOTE_BRANCHES', false),
        'ignored_directories' => [
            '.git',
            'vendor',
            'node_modules',
            'storage',
            '.idea',
            '.vscode',
            'build',
            'dist',
        ],
    ],

    'events' => [
        'retention_days' => (int) env('GIT_MEMORY_EVENTS_RETENTION_DAYS', 30),
        'dispatch_async' => (bool) env('GIT_MEMORY_EVENTS_DISPATCH_ASYNC', true),
    ],

    'hooks' => [
        'managed_hooks' => [
            'post-checkout',
            'post-commit',
            'post-merge',
            'post-rewrite',
        ],
        'php_binary' => env('GIT_MEMORY_PHP_BINARY', PHP_BINARY),
    ],

    'watcher' => [
        'engine' => env('GIT_MEMORY_WATCHER_ENGINE', 'node'),
        'node_binary' => env('GIT_MEMORY_NODE_BINARY', 'node'),
        'debounce_ms' => (int) env('GIT_MEMORY_WATCHER_DEBOUNCE_MS', 150),
        'poll_interval_ms' => (int) env('GIT_MEMORY_WATCHER_POLL_INTERVAL_MS', 250),
    ],

    'sync' => [
        'light_interval_minutes' => (int) env('GIT_MEMORY_SYNC_LIGHT_MINUTES', 5),
        'full_interval_minutes' => (int) env('GIT_MEMORY_SYNC_FULL_MINUTES', 60),
        'commits_limit_per_branch' => (int) env('GIT_MEMORY_SYNC_COMMITS_LIMIT', 50),
        'lock_seconds' => (int) env('GIT_MEMORY_SYNC_LOCK_SECONDS', 60),
    ],

    'sessions' => [
        'stale_after_minutes' => (int) env('GIT_MEMORY_SESSION_STALE_MINUTES', 240),
        'resume_recent_notes_limit' => (int) env('GIT_MEMORY_RESUME_NOTES_LIMIT', 10),
        'resume_recent_commits_limit' => (int) env('GIT_MEMORY_RESUME_COMMITS_LIMIT', 10),
        'resume_recent_events_limit' => (int) env('GIT_MEMORY_RESUME_EVENTS_LIMIT', 15),
    ],

    'api' => [
        'allow_remote' => (bool) env('GIT_MEMORY_API_ALLOW_REMOTE', false),
        'rate_limit_per_minute' => (int) env('GIT_MEMORY_API_RATE_LIMIT', 120),
        'default_per_page' => (int) env('GIT_MEMORY_API_DEFAULT_PER_PAGE', 15),
        'max_per_page' => (int) env('GIT_MEMORY_API_MAX_PER_PAGE', 100),
        'local_user_email' => env('GIT_MEMORY_LOCAL_USER_EMAIL', 'local@git-memory.local'),
    ],

    'mcp' => [
        'enabled' => (bool) env('GIT_MEMORY_MCP_ENABLED', true),
        'http_path' => env('GIT_MEMORY_MCP_HTTP_PATH', '/mcp'),
        'stdio_handle' => env('GIT_MEMORY_MCP_STDIO_HANDLE', 'git-memory'),
        'stdio_abilities' => env('GIT_MEMORY_MCP_STDIO_ABILITIES', 'read,write'),
        'stdio_token' => env('GIT_MEMORY_MCP_TOKEN'),
        'default_agent_name' => env('GIT_MEMORY_MCP_AGENT_NAME', 'local-mcp-agent'),
        'max_results' => (int) env('GIT_MEMORY_MCP_MAX_RESULTS', 50),
        'activity_retention_days' => (int) env('GIT_MEMORY_MCP_LOG_RETENTION_DAYS', 30),
        'require_proposals_for_durable_writes' => (bool) env('GIT_MEMORY_MCP_REQUIRE_PROPOSALS', false),
    ],

    'proposals' => [
        'default_ttl_hours' => (int) env('GIT_MEMORY_PROPOSAL_TTL_HOURS', 72),
        'max_payload_bytes' => (int) env('GIT_MEMORY_PROPOSAL_MAX_PAYLOAD_BYTES', 32768),
    ],
];
