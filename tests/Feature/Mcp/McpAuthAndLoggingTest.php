<?php

declare(strict_types=1);

use App\Domain\Agents\Enums\AgentActivityStatus;
use App\Domain\Agents\Models\AgentActivityLog;
use App\Domain\Agents\Models\AgentConnection;
use App\Domain\Branches\Models\Branch;
use App\Domain\Repositories\Models\Repository;
use App\Mcp\Servers\GitMemoryServer;
use App\Mcp\Tools\CreateNoteTool;
use App\Mcp\Tools\ListProjectsTool;
use App\Mcp\Tools\SyncRepositoryTool;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('enforces MCP tool abilities and logs agent connections and activities without storing secrets', function (): void {
    $user = User::factory()->create();
    $branch = Branch::factory()->create();
    $repository = Repository::factory()->create();

    // Read-only Sanctum token cannot write or sync
    Sanctum::actingAs($user, ['read']);

    GitMemoryServer::actingAs($user)->tool(ListProjectsTool::class)->assertOk();

    GitMemoryServer::actingAs($user)->tool(CreateNoteTool::class, [
        'branch_id' => $branch->id,
        'content' => 'Blocked write',
    ])->assertHasErrors()->assertSee('MCP_FORBIDDEN_ABILITY');

    GitMemoryServer::actingAs($user)->tool(SyncRepositoryTool::class, [
        'repository_id' => $repository->id,
    ])->assertHasErrors()->assertSee('MCP_FORBIDDEN_ABILITY');

    expect(AgentConnection::query()->count())->toBe(1)
        ->and(AgentActivityLog::query()->where('status', AgentActivityStatus::Success->value)->count())->toBe(1)
        ->and(AgentActivityLog::query()->where('status', AgentActivityStatus::Failure->value)->where('error_code', 'MCP_FORBIDDEN_ABILITY')->count())->toBe(2);

    // STDIO default abilities (read,write) deny sync_repository
    auth()->forgetGuards();
    config()->set('git-memory.mcp.stdio_abilities', 'read,write');
    config()->set('git-memory.mcp.stdio_token', null);

    GitMemoryServer::tool(SyncRepositoryTool::class, [
        'repository_id' => $repository->id,
    ])->assertHasErrors()->assertSee('MCP_FORBIDDEN_ABILITY');

    // Invalid STDIO token denies even read tools and never stores the plain token in logs
    $secretToken = 'super-secret-invalid-token-999';
    config()->set('git-memory.mcp.stdio_token', $secretToken);

    GitMemoryServer::tool(ListProjectsTool::class)
        ->assertHasErrors()
        ->assertSee('MCP_FORBIDDEN_ABILITY');

    $allLogsJson = json_encode(AgentActivityLog::query()->get()->toArray()) ?: '';
    $allConnectionsJson = json_encode(AgentConnection::query()->get()->toArray()) ?: '';

    expect($allLogsJson)->not->toContain($secretToken)
        ->and($allConnectionsJson)->not->toContain($secretToken);
});

it('outputs safe MCP client configuration snippets via git-memory:mcp:config', function (): void {
    $this->artisan('git-memory:mcp:config', ['--transport' => 'stdio'])
        ->expectsOutputToContain('mcp:start')
        ->assertExitCode(0);

    $this->artisan('git-memory:mcp:config', ['--transport' => 'http'])
        ->expectsOutputToContain('<YOUR_SANCTUM_TOKEN>')
        ->assertExitCode(0);
});
