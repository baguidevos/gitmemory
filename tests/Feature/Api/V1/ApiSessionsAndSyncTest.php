<?php

declare(strict_types=1);

use App\Application\Projects\Services\ProjectDiscoveryService;
use App\Domain\Branches\Models\Branch;
use App\Domain\Repositories\Models\Repository;
use App\Domain\Worktrees\Models\Worktree;
use App\Models\User;
use Tests\Support\TemporaryGitRepository;

it('executes full session lifecycle and branch resume context via API', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('dev', ['read', 'write'])->plainTextToken;

    $repository = Repository::factory()->create();
    $branch = Branch::factory()->for($repository)->create(['name' => 'feature/api-sessions']);
    $worktree = Worktree::factory()->for($repository)->for($branch)->primary()->create();

    // Start session
    $startResponse = $this->withToken($token)->postJson('/api/v1/worktrees/'.$worktree->id.'/sessions', [
        'objective' => 'Construire les endpoints sessions',
    ])
        ->assertCreated()
        ->assertJsonPath('data.status', 'active');

    $sessionId = (string) $startResponse->json('data.id');

    // Second active session on same worktree -> 409
    $this->withToken($token)->postJson('/api/v1/worktrees/'.$worktree->id.'/sessions', [
        'objective' => 'Doublon interdit',
    ])
        ->assertStatus(409)
        ->assertJsonPath('error_code', 'SESSION_ACTIVE_ALREADY_EXISTS');

    // Pause -> Resume -> Update summary -> Complete
    $this->withToken($token)->postJson('/api/v1/sessions/'.$sessionId.'/pause')
        ->assertOk()
        ->assertJsonPath('data.status', 'paused');

    $this->withToken($token)->postJson('/api/v1/sessions/'.$sessionId.'/resume')
        ->assertOk()
        ->assertJsonPath('data.status', 'active');

    $this->withToken($token)->patchJson('/api/v1/sessions/'.$sessionId.'/summary', [
        'summary' => 'Endpoints sessions testés.',
        'decisions_taken' => ['Utiliser Sanctum abilities'],
        'next_action' => 'Passer au Lot 06 MCP',
    ])
        ->assertOk()
        ->assertJsonPath('data.summary', 'Endpoints sessions testés.');

    $this->withToken($token)->postJson('/api/v1/sessions/'.$sessionId.'/complete', [
        'next_action' => 'Préparer serveur MCP',
    ])
        ->assertOk()
        ->assertJsonPath('data.status', 'completed');

    // Resuming completed session -> 409
    $this->withToken($token)->postJson('/api/v1/sessions/'.$sessionId.'/resume')
        ->assertStatus(409)
        ->assertJsonPath('error_code', 'SESSION_INVALID_TRANSITION');

    // Resume context reflects last session and explicit next_action
    $this->withToken($token)->getJson('/api/v1/branches/'.$branch->id.'/resume-context')
        ->assertOk()
        ->assertJsonPath('data.schema_version', 1)
        ->assertJsonPath('data.last_session.id', $sessionId)
        ->assertJsonPath('data.next_action', 'Préparer serveur MCP');
});

it('synchronizes a real temporary git repository via POST /api/v1/repositories/{repository}/sync', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('syncer', ['read', 'sync'])->plainTextToken;
    $temporaryRepo = TemporaryGitRepository::create('main');

    try {
        $temporaryRepo->commitFile('README.md', "# API Sync\n", 'Initial commit');
        $report = app(ProjectDiscoveryService::class)->discover($temporaryRepo->path);
        $repository = $report->branchReports[0]->repository;

        $temporaryRepo->createBranch('feature/from-api-sync');
        $temporaryRepo->commitFile('synced.txt', "ok\n", 'Synced commit');

        $this->withToken($token)->postJson('/api/v1/repositories/'.$repository->id.'/sync')
            ->assertOk()
            ->assertJsonPath('data.was_available', true)
            ->assertJsonPath('data.branches_created', 1)
            ->assertJsonPath('data.commits_created', 2);
    } finally {
        $temporaryRepo->cleanup();
    }
});
