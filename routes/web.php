<?php

declare(strict_types=1);

use App\Http\Controllers\Web\LocalAuthController;
use App\Livewire\Agents\AgentIndex;
use App\Livewire\Branches\BranchIndex;
use App\Livewire\Branches\BranchShow;
use App\Livewire\Dashboard\DashboardIndex;
use App\Livewire\History\HistoryIndex;
use App\Livewire\Notes\NoteIndex;
use App\Livewire\Projects\ProjectIndex;
use App\Livewire\Projects\ProjectShow;
use App\Livewire\Proposals\ProposalIndex;
use App\Livewire\Proposals\ProposalShow;
use App\Livewire\Repositories\RepositoryIndex;
use App\Livewire\Search\SearchIndex;
use App\Livewire\Sessions\SessionIndex;
use App\Livewire\Sessions\SessionShow;
use App\Livewire\Settings\SettingsIndex;
use App\Livewire\Tasks\TaskIndex;
use App\Livewire\Worktrees\WorktreeIndex;
use Illuminate\Support\Facades\Route;

Route::middleware('api.local')->group(function (): void {
    Route::get('/login', [LocalAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [LocalAuthController::class, 'login'])->name('login.attempt');
    Route::post('/setup', [LocalAuthController::class, 'setup'])->name('setup.store');
    Route::post('/logout', [LocalAuthController::class, 'logout'])->middleware('auth')->name('logout');

    Route::middleware('auth')->group(function (): void {
        Route::livewire('/', DashboardIndex::class)->name('dashboard');
        Route::redirect('/home', '/')->name('home');

        Route::livewire('/projects', ProjectIndex::class)->name('projects.index');
        Route::livewire('/projects/{project}', ProjectShow::class)->whereUuid('project')->name('projects.show');

        Route::livewire('/repositories', RepositoryIndex::class)->name('repositories.index');
        Route::livewire('/worktrees', WorktreeIndex::class)->name('worktrees.index');

        Route::livewire('/branches', BranchIndex::class)->name('branches.index');
        Route::livewire('/branches/{branch}', BranchShow::class)->whereUuid('branch')->name('branches.show');

        Route::livewire('/tasks', TaskIndex::class)->name('tasks.index');
        Route::livewire('/notes', NoteIndex::class)->name('notes.index');

        Route::livewire('/sessions', SessionIndex::class)->name('sessions.index');
        Route::livewire('/sessions/{session}', SessionShow::class)->whereUuid('session')->name('sessions.show');

        Route::livewire('/history', HistoryIndex::class)->name('history.index');

        Route::livewire('/proposals', ProposalIndex::class)->name('proposals.index');
        Route::livewire('/proposals/{proposal}', ProposalShow::class)->whereUuid('proposal')->name('proposals.show');

        Route::livewire('/agents', AgentIndex::class)->name('agents.index');
        Route::livewire('/search', SearchIndex::class)->name('search.index');
        Route::livewire('/settings', SettingsIndex::class)->name('settings.index');
    });
});
