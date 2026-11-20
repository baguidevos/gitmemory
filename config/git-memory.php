<?php

return [
    'git' => [
        'binary' => env('GIT_MEMORY_GIT_BINARY', 'git'),
        'timeout_seconds' => (int) env('GIT_MEMORY_GIT_TIMEOUT', 15),
    ],

    'discovery' => [
        'max_depth' => (int) env('GIT_MEMORY_DISCOVERY_MAX_DEPTH', 4),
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
];
