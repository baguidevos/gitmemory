<?php

declare(strict_types=1);

use App\Domain\Branches\Models\Branch;
use App\Domain\Repositories\Models\Repository;
use App\Domain\Sessions\Models\Session;
use App\Domain\Worktrees\Models\Worktree;
use App\Models\User;

it('manages branch memory versioning with optimistic conflict detection via API', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('editor', ['read', 'write'])->plainTextToken;
    $branch = Branch::factory()->create();

    $this->withToken($token)->getJson('/api/v1/branches/'.$branch->id.'/memory')
        ->assertOk()
        ->assertJsonPath('data', null);

    // Create v1
    $this->withToken($token)->putJson('/api/v1/branches/'.$branch->id.'/memory', [
        'objective' => 'Paiements partiels',
        'status' => 'in_progress',
        'next_action' => 'Créer le formulaire',
    ])
        ->assertOk()
        ->assertJsonPath('data.version', 1)
        ->assertJsonPath('data.content.objective', 'Paiements partiels');

    // Update to v2 with valid expected_version
    $this->withToken($token)->putJson('/api/v1/branches/'.$branch->id.'/memory', [
        'objective' => 'Paiements partiels',
        'description' => 'Formulaire implémenté.',
        'status' => 'in_progress',
        'expected_version' => 1,
    ])
        ->assertOk()
        ->assertJsonPath('data.version', 2);

    // Stale expected_version -> 409 Conflict
    $this->withToken($token)->putJson('/api/v1/branches/'.$branch->id.'/memory', [
        'objective' => 'Écriture concurrente obsolète',
        'expected_version' => 1,
    ])
        ->assertStatus(409)
        ->assertJsonPath('error_code', 'MEMORY_VERSION_CONFLICT');

    // Versions history lists v2 and v1
    $this->withToken($token)->getJson('/api/v1/branches/'.$branch->id.'/memory/versions')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.version', 2)
        ->assertJsonPath('data.1.version', 1);
});

it('performs CRUD on tasks and notes with session validation via API', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('editor', ['read', 'write'])->plainTextToken;

    $repository = Repository::factory()->create();
    $branch = Branch::factory()->for($repository)->create();
    $otherBranch = Branch::factory()->for($repository)->create();
    $worktree = Worktree::factory()->for($repository)->for($branch)->primary()->create();
    $session = Session::factory()->for($worktree)->for($branch)->create();

    // Task CRUD
    $taskResponse = $this->withToken($token)->postJson('/api/v1/branches/'.$branch->id.'/tasks', [
        'title' => 'Valider les montants',
        'priority' => 'high',
    ])->assertCreated();

    $taskId = (string) $taskResponse->json('data.id');

    $this->withToken($token)->getJson('/api/v1/branches/'.$branch->id.'/tasks?priority=high&search=montants')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->withToken($token)->patchJson('/api/v1/tasks/'.$taskId, [
        'status' => 'completed',
    ])
        ->assertOk()
        ->assertJsonPath('data.status', 'completed');

    $this->withToken($token)->deleteJson('/api/v1/tasks/'.$taskId)->assertNoContent();

    // Note CRUD with valid session
    $noteResponse = $this->withToken($token)->postJson('/api/v1/branches/'.$branch->id.'/notes', [
        'title' => 'Décision',
        'content' => 'Stocker en centimes.',
        'type' => 'technical_decision',
        'session_id' => $session->id,
    ])->assertCreated();

    $noteId = (string) $noteResponse->json('data.id');

    $this->withToken($token)->patchJson('/api/v1/notes/'.$noteId, [
        'content' => 'Stocker en centimes + devise.',
    ])
        ->assertOk()
        ->assertJsonPath('data.content', 'Stocker en centimes + devise.');

    // Session belonging to another branch -> 422
    $this->withToken($token)->postJson('/api/v1/branches/'.$otherBranch->id.'/notes', [
        'content' => 'Session incohérente',
        'session_id' => $session->id,
    ])
        ->assertUnprocessable()
        ->assertJsonPath('error_code', 'MEMORY_INVALID_CONTENT');

    $this->withToken($token)->deleteJson('/api/v1/notes/'.$noteId)->assertNoContent();
});
