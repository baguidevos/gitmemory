<?php

declare(strict_types=1);

use App\Providers\NativeAppServiceProvider;

return [
    'version' => env('NATIVEPHP_APP_VERSION', '1.0.0'),
    'app_id' => env('NATIVEPHP_APP_ID', 'com.gitmemory.desktop'),
    'deeplink_scheme' => env('NATIVEPHP_DEEPLINK_SCHEME', 'gitmemory'),
    'author' => env('NATIVEPHP_APP_AUTHOR', 'Git Memory'),
    'copyright' => env('NATIVEPHP_APP_COPYRIGHT'),
    'description' => env('NATIVEPHP_APP_DESCRIPTION', 'Local-first contextual memory workspace for Git projects and AI coding agents.'),
    'website' => env('NATIVEPHP_APP_WEBSITE', 'http://127.0.0.1:8000'),
    'repository' => [
        'type' => env('NATIVEPHP_REPOSITORY_TYPE', 'git'),
        'url' => env('NATIVEPHP_REPOSITORY_URL'),
    ],
    'provider' => NativeAppServiceProvider::class,
    'cleanup_env_keys' => [
        'AWS_*',
        'AZURE_*',
        'GITHUB_*',
        'DO_SPACES_*',
        '*_SECRET',
        '*_TOKEN',
        'GIT_MEMORY_MCP_TOKEN',
        'NATIVEPHP_UPDATER_PATH',
    ],
    'cleanup_exclude_files' => [
        'build',
        'temp',
        'content',
        'node_modules',
        '*/tests',
    ],
    'updater' => [
        'enabled' => false,
    ],
];
