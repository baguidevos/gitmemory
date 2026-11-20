<?php

declare(strict_types=1);

use App\Domain\Branches\Enums\BranchPriority;
use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
use App\Domain\Projects\Enums\ProjectStatus;
use App\Domain\Projects\Models\Project;
use App\Domain\Repositories\Models\Repository;
use App\Domain\Worktrees\Models\Worktree;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

it('creates domain models with UUIDs, enums, and relationships', function (): void {
    $project = Project::factory()->create([
        'name' => 'SmileStock',
        'status' => ProjectStatus::Active,
    ]);

    $repository = Repository::factory()->for($project)->create([
        'name' => 'smilestock-api',
    ]);

    $branch = Branch::factory()->for($repository)->create([
        'name' => 'feature/partial-payments',
        'status' => BranchStatus::InProgress,
        'priority' => BranchPriority::High,
    ]);

    $worktree = Worktree::factory()
        ->for($repository)
        ->for($branch)
        ->primary()
        ->create();

    expect(Str::isUuid($project->id))->toBeTrue()
        ->and(Str::isUuid($repository->id))->toBeTrue()
        ->and(Str::isUuid($branch->id))->toBeTrue()
        ->and(Str::isUuid($worktree->id))->toBeTrue()
        ->and($project->status)->toBe(ProjectStatus::Active)
        ->and($branch->status)->toBe(BranchStatus::InProgress)
        ->and($branch->priority)->toBe(BranchPriority::High)
        ->and($project->repositories)->toHaveCount(1)
        ->and($project->branches)->toHaveCount(1)
        ->and($repository->branches)->toHaveCount(1)
        ->and($repository->worktrees)->toHaveCount(1)
        ->and($worktree->branch?->is($branch))->toBeTrue()
        ->and($branch->worktrees)->toHaveCount(1);
});

it('enforces unique normalized repository paths and unique branch names per repository', function (): void {
    $project = Project::factory()->create();

    $repository = Repository::factory()->for($project)->create([
        'normalized_path' => 'c:/projects/demo',
    ]);

    expect(fn () => Repository::factory()->for($project)->create([
        'normalized_path' => 'c:/projects/demo',
    ]))->toThrow(QueryException::class);

    Branch::factory()->for($repository)->create(['name' => 'main']);

    expect(fn () => Branch::factory()->for($repository)->create(['name' => 'main']))
        ->toThrow(QueryException::class);
});
