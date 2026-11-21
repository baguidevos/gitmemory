<?php

declare(strict_types=1);

use App\Providers\NativeAppServiceProvider;

return [
    'version' => env('NATIVEPHP_APP_VERSION', '1.0.0'),
    'app_id' => env('NATIVEPHP_APP_ID', 'com.gitmemory.desktop'),
    'deeplink_scheme' => env('NATIVEPHP_DEEPLINK_SCHEME', 'gitmemory'),
    'author' => env('NATIVEPHP_APP_AUTHOR', 'Git Memory'),
    'copyright' => env('NATIVEPHP_APP_COPYRIGHT', 'Copyright © Git Memory'),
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
        'GITHUB_TOKEN',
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
        'releases',
        '*/tests',
    ],
    'updater' => [
        // Silent background download + non-blocking restart prompt; installs automatically on quit if deferred.
        'enabled' => env('NATIVEPHP_UPDATER_ENABLED', true),
        'auto_download' => env('NATIVEPHP_UPDATER_AUTO_DOWNLOAD', true),
        'auto_install_on_app_quit' => env('NATIVEPHP_AUTO_INSTALL_ON_APP_QUIT', true),
        'default' => env('NATIVEPHP_UPDATER_PROVIDER', 'github'),
        'providers' => [
            'github' => [
                'driver' => 'github',
                'repo' => env('GITHUB_REPO'),
                'owner' => env('GITHUB_OWNER'),
                'token' => env('GITHUB_TOKEN'),
                'vPrefixedTagName' => env('GITHUB_V_PREFIXED_TAG_NAME', true),
                'private' => env('GITHUB_PRIVATE', false),
                'autoupdate_token' => env('GITHUB_AUTOUPDATE_TOKEN'),
                'channel' => env('GITHUB_CHANNEL', 'latest'),
                'releaseType' => env('GITHUB_RELEASE_TYPE', 'release'),
            ],
            's3' => [
                'driver' => 's3',
                'key' => env('AWS_ACCESS_KEY_ID'),
                'secret' => env('AWS_SECRET_ACCESS_KEY'),
                'region' => env('AWS_DEFAULT_REGION'),
                'bucket' => env('AWS_BUCKET'),
                'endpoint' => env('AWS_ENDPOINT'),
                'path' => env('NATIVEPHP_UPDATER_PATH'),
                'public_url' => env('AWS_PUBLIC_URL'),
            ],
            'spaces' => [
                'driver' => 'spaces',
                'key' => env('DO_SPACES_KEY_ID'),
                'secret' => env('DO_SPACES_SECRET_ACCESS_KEY'),
                'name' => env('DO_SPACES_NAME'),
                'region' => env('DO_SPACES_REGION'),
                'path' => env('NATIVEPHP_UPDATER_PATH'),
            ],
        ],
    ],
    'queue_workers' => [
        'default' => [
            'queues' => ['default'],
            'memory_limit' => 128,
            'timeout' => 60,
            'sleep' => 3,
        ],
    ],
    'prebuild' => [
        'npm run build',
    ],
    'postbuild' => [],
    'nsis' => [
        'delete_app_data_on_uninstall' => env('NATIVEPHP_NSIS_DELETE_APP_DATA', false),
    ],
    'binary_path' => env('NATIVEPHP_PHP_BINARY_PATH'),
];
