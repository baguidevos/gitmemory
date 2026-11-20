<?php

declare(strict_types=1);

use App\Domain\Branches\Models\Branch;
use App\Domain\Projects\Models\Project;
use App\Domain\Repositories\Models\Repository;
use Tests\Support\TemporaryGitRepository;

it('discovers a git repository via the git-memory:discover artisan command', function (): void {
    $temporaryRepo = TemporaryGitRepository::create('main');

    try {
        $temporaryRepo->commitFile('README.md', "# CLI Test\n", 'Initial commit');
        $temporaryRepo->createBranch('feature/cli-test');
        $temporaryRepo->commitFile('cli.php', "<?php\n", 'Add CLI feature');

        $this->artisan('git-memory:discover', [
            'path' => $temporaryRepo->path,
            '--project' => 'CLI Project',
        ])
            ->expectsOutputToContain('Project "CLI Project"')
            ->assertExitCode(0);

        expect(Project::query()->where('name', 'CLI Project')->exists())->toBeTrue()
            ->and(Repository::query()->count())->toBe(1)
            ->and(Branch::query()->count())->toBe(2);
    } finally {
        $temporaryRepo->cleanup();
    }
});

it('returns a failure exit code when discovering an invalid path', function (): void {
    $this->artisan('git-memory:discover', [
        'path' => '/non/existent/git-memory-path-12345',
    ])
        ->expectsOutputToContain('GIT_INVALID_PATH')
        ->assertExitCode(1);
});
