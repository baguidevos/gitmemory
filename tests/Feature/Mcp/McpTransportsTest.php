<?php

declare(strict_types=1);

use App\Models\User;
use Symfony\Component\Process\Process;

it('handles real Streamable HTTP MCP JSON-RPC requests with Sanctum auth and localhost guard', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('mcp-http-client', ['read', 'write'])->plainTextToken;

    $initializePayload = [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'initialize',
        'params' => [
            'protocolVersion' => '2025-03-26',
            'capabilities' => [],
            'clientInfo' => ['name' => 'PestHttpClient', 'version' => '1.0.0'],
        ],
    ];

    // Unauthenticated -> 401
    $this->postJson('/mcp', $initializePayload)->assertUnauthorized();

    // Remote non-loopback IP -> 403
    $this->withToken($token)
        ->withServerVariables(['REMOTE_ADDR' => '10.0.0.42'])
        ->postJson('/mcp', $initializePayload)
        ->assertForbidden();

    // Authenticated localhost -> valid JSON-RPC initialize + tools/list
    $initResponse = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
        ->withToken($token)
        ->postJson('/mcp', $initializePayload)
        ->assertOk();

    expect($initResponse->json('jsonrpc'))->toBe('2.0')
        ->and($initResponse->json('result.serverInfo.name'))->toBe('Git Memory');

    $toolsListResponse = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
        ->withToken($token)
        ->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'tools/list',
            'params' => [],
        ])
        ->assertOk();

    $toolNames = collect($toolsListResponse->json('result.tools'))->pluck('name')->all();

    expect($toolNames)->toContain('list_projects', 'prepare_branch_resume', 'search_memory', 'start_session');
});

it('handles real STDIO MCP JSON-RPC initialize and tools/list cleanly without stray stdout text', function (): void {
    $initializeLine = json_encode([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'initialize',
        'params' => [
            'protocolVersion' => '2025-03-26',
            'capabilities' => (object) [],
            'clientInfo' => ['name' => 'PestStdioClient', 'version' => '1.0.0'],
        ],
    ], JSON_THROW_ON_ERROR);

    $toolsListLine = json_encode([
        'jsonrpc' => '2.0',
        'id' => 2,
        'method' => 'tools/list',
        'params' => (object) [],
    ], JSON_THROW_ON_ERROR);

    $stdioProcess = new Process(
        command: [PHP_BINARY, base_path('artisan'), 'mcp:start', 'git-memory'],
        cwd: base_path(),
        input: $initializeLine."\n".$toolsListLine."\n",
        timeout: 15,
    );

    $stdioProcess->run();

    $stdoutLines = array_values(array_filter(
        preg_split('/\R/', trim($stdioProcess->getOutput())) ?: [],
        static fn (string $line): bool => $line !== '',
    ));

    expect($stdioProcess->isSuccessful())->toBeTrue()
        ->and(count($stdoutLines))->toBeGreaterThanOrEqual(2);

    $decodedResponses = [];

    foreach ($stdoutLines as $line) {
        $decoded = json_decode($line, true);
        expect($decoded)->toBeArray()
            ->and($decoded['jsonrpc'] ?? null)->toBe('2.0');
        $decodedResponses[$decoded['id'] ?? 'none'] = $decoded;
    }

    expect($decodedResponses[1]['result']['serverInfo']['name'] ?? null)->toBe('Git Memory');

    $toolNames = collect($decodedResponses[2]['result']['tools'] ?? [])->pluck('name')->all();
    expect($toolNames)->toContain('list_projects', 'prepare_branch_resume', 'update_branch_memory');
});
