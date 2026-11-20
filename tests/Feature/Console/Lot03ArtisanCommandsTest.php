<?php

declare(strict_types=1);

use App\Application\Projects\Services\ProjectDiscoveryService;
use App\Domain\Events\Models\GitEvent;
use Illuminate\Support\Facades\Queue;
use Tests\Support\TemporaryGitRepository;

it('runs git-memory:sync, hooks-install, hook-ingest, hooks-remove, watch --once, and health commands', function (): void {
    Queue::fake();
    $temporaryRepo = TemporaryGitRepository::create('main');

    try {
        $temporaryRepo->commitFile('README.md', "# Commands\n", 'Initial commit');
        $report = app(ProjectDiscoveryService::class)->discover($temporaryRepo->path, projectName: 'Commands Project');
        $repository = $report->branchReports[0]->repository;

        $this->artisan('git-memory:sync', ['--all' => true])
            ->assertExitCode(0);

        $this->artisan('git-memory:hooks-install', ['repository' => $repository->id])
            ->expectsOutputToContain('Installed 4 hook(s)')
            ->assertExitCode(0);

        $this->artisan('git-memory:hook-ingest', [
            '--hook' => 'post-commit',
            '--repo' => $repository->path,
        ])->assertExitCode(0);

        expect(GitEvent::query()->where('repository_id', $repository->id)->count())->toBe(1);

        $this->artisan('git-memory:watch', [
            'repository' => $repository->id,
            '--once' => true,
        ])->assertExitCode(0);

        $this->artisan('git-memory:health')
            ->expectsOutputToContain('SQLite')
            ->expectsOutputToContain('Git CLI')
            ->assertExitCode(0);

        $this->artisan('git-memory:hooks-remove', ['repository' => $repository->id])
            ->expectsOutputToContain('Removed 4 hook(s)')
            ->assertExitCode(0);
    } finally {
        $temporaryRepo->cleanup();
    }
});
