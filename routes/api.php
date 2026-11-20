<?php

use App\Http\Api\V1\Controllers\BranchController;
use App\Http\Api\V1\Controllers\BranchMemoryController;
use App\Http\Api\V1\Controllers\GitEventController;
use App\Http\Api\V1\Controllers\NoteController;
use App\Http\Api\V1\Controllers\ProjectController;
use App\Http\Api\V1\Controllers\ProposalController;
use App\Http\Api\V1\Controllers\RepositoryController;
use App\Http\Api\V1\Controllers\SearchController;
use App\Http\Api\V1\Controllers\SessionController;
use App\Http\Api\V1\Controllers\TaskController;
use App\Http\Api\V1\Controllers\WorktreeController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')
    ->middleware(['api.local', 'auth:sanctum', 'throttle:api-local'])
    ->group(function (): void {
        // Read endpoints (require "read" ability)
        Route::middleware('api.ability:read')->group(function (): void {
            Route::get('/projects', [ProjectController::class, 'index']);
            Route::get('/projects/{project}', [ProjectController::class, 'show'])->whereUuid('project');
            Route::get('/projects/{project}/repositories', [ProjectController::class, 'repositories'])->whereUuid('project');

            Route::get('/repositories', [RepositoryController::class, 'index']);
            Route::get('/repositories/{repository}', [RepositoryController::class, 'show'])->whereUuid('repository');
            Route::get('/repositories/{repository}/worktrees', [RepositoryController::class, 'worktrees'])->whereUuid('repository');

            Route::get('/worktrees', [WorktreeController::class, 'index']);
            Route::get('/worktrees/{worktree}', [WorktreeController::class, 'show'])->whereUuid('worktree');
            Route::get('/worktrees/{worktree}/branches', [WorktreeController::class, 'branches'])->whereUuid('worktree');
            Route::get('/worktrees/{worktree}/sessions', [WorktreeController::class, 'sessions'])->whereUuid('worktree');

            Route::get('/branches', [BranchController::class, 'index']);
            Route::get('/branches/{branch}', [BranchController::class, 'show'])->whereUuid('branch');
            Route::get('/branches/{branch}/commits', [BranchController::class, 'commits'])->whereUuid('branch');
            Route::get('/branches/{branch}/memory', [BranchMemoryController::class, 'show'])->whereUuid('branch');
            Route::get('/branches/{branch}/memory/versions', [BranchMemoryController::class, 'versions'])->whereUuid('branch');
            Route::get('/branches/{branch}/resume-context', [BranchController::class, 'resumeContext'])->whereUuid('branch');

            Route::get('/branches/{branch}/tasks', [TaskController::class, 'index'])->whereUuid('branch');
            Route::get('/tasks/{task}', [TaskController::class, 'show'])->whereUuid('task');

            Route::get('/branches/{branch}/notes', [NoteController::class, 'index'])->whereUuid('branch');
            Route::get('/notes/{note}', [NoteController::class, 'show'])->whereUuid('note');

            Route::get('/sessions', [SessionController::class, 'index']);
            Route::get('/sessions/{session}', [SessionController::class, 'show'])->whereUuid('session');

            Route::get('/git-events', [GitEventController::class, 'index']);
            Route::get('/git-events/{event}', [GitEventController::class, 'show'])->whereUuid('event');

            Route::get('/search', [SearchController::class, 'index']);

            Route::get('/proposals', [ProposalController::class, 'index']);
            Route::get('/proposals/{proposal}', [ProposalController::class, 'show'])->whereUuid('proposal');
        });

        // Write endpoints (require "write" ability)
        Route::middleware('api.ability:write')->group(function (): void {
            Route::put('/branches/{branch}/memory', [BranchMemoryController::class, 'update'])->whereUuid('branch');

            Route::post('/branches/{branch}/tasks', [TaskController::class, 'store'])->whereUuid('branch');
            Route::patch('/tasks/{task}', [TaskController::class, 'update'])->whereUuid('task');
            Route::delete('/tasks/{task}', [TaskController::class, 'destroy'])->whereUuid('task');

            Route::post('/branches/{branch}/notes', [NoteController::class, 'store'])->whereUuid('branch');
            Route::patch('/notes/{note}', [NoteController::class, 'update'])->whereUuid('note');
            Route::delete('/notes/{note}', [NoteController::class, 'destroy'])->whereUuid('note');

            Route::post('/worktrees/{worktree}/sessions', [SessionController::class, 'start'])->whereUuid('worktree');
            Route::post('/sessions/{session}/pause', [SessionController::class, 'pause'])->whereUuid('session');
            Route::post('/sessions/{session}/resume', [SessionController::class, 'resume'])->whereUuid('session');
            Route::post('/sessions/{session}/complete', [SessionController::class, 'complete'])->whereUuid('session');
            Route::patch('/sessions/{session}/summary', [SessionController::class, 'updateSummary'])->whereUuid('session');

            Route::post('/proposals', [ProposalController::class, 'store']);
        });

        // Approval endpoints (require dedicated human "approve" ability)
        Route::middleware('api.ability:approve')->group(function (): void {
            Route::post('/proposals/{proposal}/approve', [ProposalController::class, 'approve'])->whereUuid('proposal');
            Route::post('/proposals/{proposal}/reject', [ProposalController::class, 'reject'])->whereUuid('proposal');
            Route::post('/proposals/{proposal}/apply', [ProposalController::class, 'apply'])->whereUuid('proposal');
        });

        // Sync endpoints (require "sync" ability)
        Route::middleware('api.ability:sync')->group(function (): void {
            Route::post('/repositories/{repository}/sync', [RepositoryController::class, 'sync'])->whereUuid('repository');
        });
    });
