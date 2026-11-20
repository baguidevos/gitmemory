<?php

declare(strict_types=1);

use App\Domain\Branches\Models\Branch;
use App\Domain\Repositories\Models\Repository;
use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

it('rejects unauthenticated, invalid, revoked, insufficient-ability, and remote requests', function (): void {
    $branch = Branch::factory()->create();
    $repository = Repository::factory()->create();
    $user = User::factory()->create();

    // 1. Missing token -> 401
    $this->getJson('/api/v1/projects')->assertUnauthorized();

    // 2. Invalid token -> 401
    $this->withToken('invalid-token-value')
        ->getJson('/api/v1/projects')
        ->assertUnauthorized();

    // 3. Token without read ability -> 403
    $writeOnlyToken = $user->createToken('write-only', ['write'])->plainTextToken;
    $this->withToken($writeOnlyToken)
        ->getJson('/api/v1/projects')
        ->assertForbidden()
        ->assertJsonPath('error_code', 'API_FORBIDDEN_ABILITY');

    // 4. Token with read-only cannot write or sync -> 403
    auth()->forgetGuards();
    $readOnlyToken = $user->createToken('read-only', ['read'])->plainTextToken;
    $this->withToken($readOnlyToken)
        ->postJson('/api/v1/branches/'.$branch->id.'/tasks', ['title' => 'Blocked task'])
        ->assertForbidden()
        ->assertJsonPath('error_code', 'API_FORBIDDEN_ABILITY');

    $this->withToken($readOnlyToken)
        ->postJson('/api/v1/repositories/'.$repository->id.'/sync')
        ->assertForbidden()
        ->assertJsonPath('error_code', 'API_FORBIDDEN_ABILITY');

    // 5. Revoked token -> 401
    auth()->forgetGuards();
    $revokable = $user->createToken('revokable', ['read']);
    $plainRevokable = $revokable->plainTextToken;
    $revokable->accessToken->delete();

    $this->withToken($plainRevokable)
        ->getJson('/api/v1/projects')
        ->assertUnauthorized();

    // 6. Remote non-loopback IP is blocked by default -> 403
    auth()->forgetGuards();
    $fullToken = $user->createToken('full', ['read', 'write', 'sync'])->plainTextToken;
    $this->withToken($fullToken)
        ->withServerVariables(['REMOTE_ADDR' => '192.168.1.55'])
        ->getJson('/api/v1/projects')
        ->assertForbidden()
        ->assertJsonPath('error_code', 'API_REMOTE_ACCESS_DISABLED');

    // 7. Rejects unauthorized extra fields on write endpoints -> 422
    $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
        ->withToken($fullToken)
        ->postJson('/api/v1/branches/'.$branch->id.'/tasks', [
            'title' => 'Valid title',
            'is_admin' => true,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['is_admin']);

    // 8. Invalid UUID returns 404 (not matched by whereUuid)
    $this->withToken($fullToken)
        ->getJson('/api/v1/projects/not-a-uuid')
        ->assertNotFound();
});

it('creates and revokes local Sanctum tokens via Artisan commands', function (): void {
    $this->artisan('git-memory:token:create', [
        'name' => 'cli-integration',
        '--abilities' => 'read,write',
    ])
        ->expectsOutputToContain('Token "cli-integration" created')
        ->assertExitCode(0);

    $token = PersonalAccessToken::query()->where('name', 'cli-integration')->firstOrFail();

    $this->artisan('git-memory:token:revoke', [
        'id' => (string) $token->id,
    ])
        ->expectsOutputToContain('has been revoked')
        ->assertExitCode(0);

    expect(PersonalAccessToken::query()->whereKey($token->id)->exists())->toBeFalse();
});
