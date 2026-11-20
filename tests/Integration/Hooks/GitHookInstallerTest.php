<?php

declare(strict_types=1);

use App\Application\Projects\Services\ProjectDiscoveryService;
use App\Infrastructure\Git\Hooks\GitHookInstaller;
use Tests\Support\TemporaryGitRepository;

it('installs relay hooks, preserves and restores existing user hooks, and avoids duplicates on reinstall', function (): void {
    $temporaryRepo = TemporaryGitRepository::create('main');

    try {
        $temporaryRepo->commitFile('README.md', "# Hooks Test\n", 'Initial commit');
        $report = app(ProjectDiscoveryService::class)->discover($temporaryRepo->path);
        $repository = $report->branchReports[0]->repository;

        $installer = app(GitHookInstaller::class);
        $hooksDir = $temporaryRepo->path.DIRECTORY_SEPARATOR.'.git'.DIRECTORY_SEPARATOR.'hooks';
        $existingHookPath = $hooksDir.DIRECTORY_SEPARATOR.'post-commit';
        $originalScript = "#!/bin/sh\necho \"custom-user-hook\" >> \"".str_replace('\\', '/', $temporaryRepo->path)."/hook-ran.log\"\n";

        file_put_contents($existingHookPath, $originalScript);
        @chmod($existingHookPath, 0755);

        // 1. Install relay hooks
        $installReport = $installer->install($repository);

        expect($installReport->installed)->toContain('post-checkout', 'post-commit', 'post-merge', 'post-rewrite')
            ->and($installReport->preservedExisting)->toBe(['post-commit'])
            ->and(is_file($existingHookPath.GitHookInstaller::BACKUP_SUFFIX))->toBeTrue()
            ->and((string) file_get_contents($existingHookPath))->toContain(GitHookInstaller::MANAGED_MARKER);

        // 2. Reinstalling must be idempotent and must not overwrite the backup
        $reinstallReport = $installer->install($repository);
        expect($reinstallReport->preservedExisting)->toBe([])
            ->and((string) file_get_contents($existingHookPath.GitHookInstaller::BACKUP_SUFFIX))->toBe($originalScript);

        // 3. Running a real git commit must still execute the preserved user hook!
        $temporaryRepo->commitFile('test.txt', "hello\n", 'Trigger post-commit relay');
        $logFile = $temporaryRepo->path.DIRECTORY_SEPARATOR.'hook-ran.log';

        expect(is_file($logFile))->toBeTrue()
            ->and(trim((string) file_get_contents($logFile)))->toBe('custom-user-hook');

        // 4. Removing hooks must restore the original user hook intact
        $removeReport = $installer->remove($repository);

        expect($removeReport->removed)->toHaveCount(4)
            ->and($removeReport->restoredExisting)->toBe(['post-commit'])
            ->and(is_file($existingHookPath.GitHookInstaller::BACKUP_SUFFIX))->toBeFalse()
            ->and((string) file_get_contents($existingHookPath))->toBe($originalScript);
    } finally {
        $temporaryRepo->cleanup();
    }
});

it('resolves the shared hooks directory properly when a repository has secondary worktrees', function (): void {
    $temporaryRepo = TemporaryGitRepository::create('main');

    try {
        $temporaryRepo->commitFile('README.md', "# Worktree Hooks\n", 'Init');
        $temporaryRepo->addWorktree('feature/wt-hooks');

        $report = app(ProjectDiscoveryService::class)->discover($temporaryRepo->path);
        $repository = $report->branchReports[0]->repository;

        $installer = app(GitHookInstaller::class);
        $installReport = $installer->install($repository);

        expect($installer->inspect($repository)['post-checkout'])->toBe('installed')
            ->and(realpath($installReport->hooksDirectory))
            ->toBe(realpath($temporaryRepo->path.DIRECTORY_SEPARATOR.'.git'.DIRECTORY_SEPARATOR.'hooks'));
    } finally {
        $temporaryRepo->cleanup();
    }
});
