<?php

declare(strict_types=1);

use App\Domain\Agents\Models\AgentConnection;
use App\Domain\Branches\Models\Branch;
use App\Domain\Events\Models\GitEvent;
use App\Domain\Projects\Models\Project;
use App\Domain\Proposals\Models\AiProposal;
use App\Domain\Repositories\Models\Repository;
use App\Domain\Sessions\Models\Session;
use App\Domain\Worktrees\Models\Worktree;
use App\Models\User;

it('redirects guests to login and supports initial local setup, login, and logout', function (): void {
    $this->get('/')->assertRedirect(route('login'));

    // First launch shows initial setup form when no user exists
    $this->get('/login')
        ->assertOk()
        ->assertSee("Initialiser l'espace local", false);

    $this->post('/setup', [
        'name' => 'Dev Local',
        'email' => 'dev@git-memory.local',
        'password' => 'secret1234',
        'password_confirmation' => 'secret1234',
    ])->assertRedirect(route('dashboard'));

    expect(User::query()->where('email', 'dev@git-memory.local')->exists())->toBeTrue();

    // Logout and log back in
    $this->post('/logout')->assertRedirect(route('login'));

    $this->post('/login', [
        'email' => 'dev@git-memory.local',
        'password' => 'wrong-password',
    ])->assertSessionHasErrors('email');

    $this->post('/login', [
        'email' => 'dev@git-memory.local',
        'password' => 'secret1234',
    ])->assertRedirect(route('dashboard'));
});

it('renders all main application pages for an authenticated local human without exposing secrets', function (): void {
    config()->set('git-memory.mcp.stdio_token', 'super-secret-token-value');

    $user = User::factory()->create();
    $project = Project::factory()->create(['name' => 'GitMemoryApp']);
    $repository = Repository::factory()->for($project)->create(['name' => 'git-memory-repo']);
    $branch = Branch::factory()->for($repository)->create(['name' => 'feature/ui']);
    $worktree = Worktree::factory()->for($repository)->for($branch)->primary()->create();
    $session = Session::factory()->for($worktree)->for($branch)->create();
    $proposal = AiProposal::factory()->create(['target_id' => $branch->id, 'title' => 'Proposition UI']);
    AgentConnection::factory()->create(['agent_key' => 'claude-local']);
    GitEvent::factory()->for($repository)->create(['branch_id' => $branch->id, 'worktree_id' => $worktree->id]);

    $this->actingAs($user);

    $this->get(route('dashboard'))->assertOk()->assertSee('Dashboard');
    $this->get(route('projects.index'))->assertOk()->assertSee('GitMemoryApp');
    $this->get(route('projects.show', $project))->assertOk()->assertSee('git-memory-repo');
    $this->get(route('repositories.index'))->assertOk()->assertSee('git-memory-repo');
    $this->get(route('worktrees.index'))->assertOk()->assertSee('Worktrees');
    $this->get(route('branches.index'))->assertOk()->assertSee('feature/ui');
    $this->get(route('branches.show', $branch))->assertOk()->assertSee('feature/ui');
    $this->get(route('tasks.index'))->assertOk()->assertSee('Tâches');
    $this->get(route('notes.index'))->assertOk()->assertSee('Notes');
    $this->get(route('sessions.index'))->assertOk()->assertSee('Sessions de développement');
    $this->get(route('sessions.show', $session))->assertOk()->assertSee('Résumé de session');
    $this->get(route('history.index'))->assertOk()->assertSee('Historique Git');
    $this->get(route('proposals.index'))->assertOk()->assertSee('Proposition UI');
    $this->get(route('proposals.show', $proposal))->assertOk()->assertSee('Proposition UI');
    $this->get(route('agents.index'))->assertOk()->assertSee('claude-local');
    $this->get(route('search.index'))->assertOk()->assertSee('Recherche globale');

    // Settings never leaks secrets
    $this->get(route('settings.index'))
        ->assertOk()
        ->assertSee('Oui (masqué)')
        ->assertDontSee('super-secret-token-value');
});
