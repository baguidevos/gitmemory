<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;

final class GitMemoryMcpConfigCommand extends Command
{
    protected $signature = 'git-memory:mcp:config
        {--transport=stdio : Transport snippet to display (stdio or http)}';

    protected $description = 'Display safe MCP client configuration snippets for Codex, Claude Code, and Cursor.';

    public function handle(): int
    {
        $transport = strtolower((string) $this->option('transport'));
        $handle = config('git-memory.mcp.stdio_handle', 'git-memory');
        $stdioHandle = is_string($handle) ? $handle : 'git-memory';

        if ($transport === 'http') {
            $httpPath = config('git-memory.mcp.http_path', '/mcp');
            $url = rtrim((string) config('app.url', 'http://127.0.0.1:8000'), '/').(is_string($httpPath) ? $httpPath : '/mcp');

            $snippet = [
                'mcpServers' => [
                    'git-memory' => [
                        'url' => $url,
                        'headers' => [
                            'Authorization' => 'Bearer <YOUR_SANCTUM_TOKEN>',
                        ],
                    ],
                ],
            ];

            $this->line(json_encode($snippet, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        }

        $snippet = [
            'mcpServers' => [
                'git-memory' => [
                    'command' => PHP_BINARY,
                    'args' => [
                        base_path('artisan'),
                        'mcp:start',
                        $stdioHandle,
                    ],
                    'cwd' => base_path(),
                    'env' => [
                        'GIT_MEMORY_MCP_AGENT_NAME' => 'local-agent',
                        'GIT_MEMORY_MCP_STDIO_ABILITIES' => 'read,write',
                    ],
                ],
            ],
        ];

        $this->line(json_encode($snippet, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
