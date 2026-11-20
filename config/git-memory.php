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
];
