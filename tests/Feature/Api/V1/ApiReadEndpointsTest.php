<?php

declare(strict_types=1);

use App\Application\Memory\Actions\CreateBranchMemory;
use App\Domain\Branches\Models\Branch;
use App\Domain\Commits\Models\BranchCommit;
use App\Domain\Commits\Models\Commit;
use App\Domain\Events\Enums\GitEventType;
use App\Domain\Events\Models\GitEvent;
use App\Domain\Projects\Models\Project;
use App\Domain\Repositories\Models\Repository;
use App\Domain\Sessions\Models\Session;
use App\Domain\Worktrees\Models\Worktree;
use App\Models\User;

it('exposes read endpoints with consistent JSON pagination, filtering, and FTS5 search', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('reader', ['read'])->plainTextToken;

    $project = Project::factory()->create(['name' => 'SmileStock']);
    $repository = Repository::factory()->for($project)->create(['name' => 'smilestock-api']);
    $branch = Branch::factory()->for($repository)->create(['name' => 'feature/api-read']);
    $worktree = Worktree::factory()->for($repository)->for($branch)->primary()->create();
    $session = Session::factory()->for($worktree)->for($branch)->create();

    $commit = Commit::factory()->for($repository)->create(['message' => 'Initial API commit']);
    BranchCommit::query()->create([
        'branch_id' => $branch->id,
        'commit_id' => $commit->id,
        'observed_at' => now(),
    ]);

    $event = GitEvent::factory()->for($repository)->create([
        'worktree_id' => $worktree->id,
        'branch_id' => $branch->id,
        'event_type' => GitEventType::CommitCreated,
    ]);

    app(CreateBranchMemory::class)->execute($branch, [
        'objective' => 'Exposer API REST locale',
    ]);

    $this->withToken($token)->getJson('/api/v1/projects')
        ->assertOk()
        ->assertJsonPath('data.0.id', $project->id)
        ->assertJsonStructure(['data', 'links', 'meta']);

    $this->withToken($token)->getJson('/api/v1/projects/'.$project->id)
        ->assertOk()
        ->assertJsonPath('data.name', 'SmileStock');

    $this->withToken($token)->getJson('/api/v1/projects/'.$project->id.'/repositories')
        ->assertOk()
        ->assertJsonPath('data.0.id', $repository->id);

    $this->withToken($token)->getJson('/api/v1/repositories/'.$repository->id.'/worktrees')
        ->assertOk()
        ->assertJsonPath('data.0.id', $worktree->id);

    $this->withToken($token)->getJson('/api/v1/worktrees/'.$worktree->id.'/branches')
        ->assertOk()
        ->assertJsonPath('data.0.id', $branch->id);

    $this->withToken($token)->getJson('/api/v1/worktrees/'.$worktree->id.'/sessions')
        ->assertOk()
        ->assertJsonPath('data.0.id', $session->id);

    $this->withToken($token)->getJson('/api/v1/branches/'.$branch->id.'/commits')
        ->assertOk()
        ->assertJsonPath('data.0.hash', $commit->hash);

    $this->withToken($token)->getJson('/api/v1/git-events?event_type=commit_created&processed=0')
        ->assertOk()
        ->assertJsonPath('data.0.id', $event->id);

    $this->withToken($token)->getJson('/api/v1/git-events/'.$event->id)
        ->assertOk()
        ->assertJsonPath('data.event_type', 'commit_created');

    $this->withToken($token)->getJson('/api/v1/search?q=locale')
        ->assertOk()
        ->assertJsonPath('data.0.branch_id', $branch->id);

    // Invalid pagination parameter -> 422
    $this->withToken($token)->getJson('/api/v1/projects?per_page=999')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['per_page']);
});
