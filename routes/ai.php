<?php

use App\Mcp\Servers\GitMemoryServer;
use Laravel\Mcp\Facades\Mcp;

$httpPath = config('git-memory.mcp.http_path', '/mcp');
$stdioHandle = config('git-memory.mcp.stdio_handle', 'git-memory');

Mcp::web(is_string($httpPath) ? $httpPath : '/mcp', GitMemoryServer::class)
    ->middleware(['api.local', 'auth:sanctum', 'throttle:api-local']);

Mcp::local(is_string($stdioHandle) ? $stdioHandle : 'git-memory', GitMemoryServer::class);
