<?php

declare(strict_types=1);

use App\Infrastructure\Git\Clients\NativeGitClient;
use App\Infrastructure\Git\Enums\GitErrorCode;
use App\Infrastructure\Git\Exceptions\GitException;
use Tests\Support\TemporaryGitRepository;

it('inspects branches, commits, status, diff, remote, and worktrees on a real git repository', function (): void {
    $temporaryRepo = TemporaryGitRepository::create('main');
    $client = new NativeGitClient;

    try {
        $initialHash = $temporaryRepo->commitFile('README.md', "# Git Memory\n", 'Initial commit');
        $temporaryRepo->addRemote('origin', 'https://example.local/git-memory.git');

        $temporaryRepo->createBranch('feature/payments');
        $featureHash = $temporaryRepo->commitFile('payments.txt', "partial payments\n", 'Add payments stub');

        $temporaryRepo->checkout('main');
        $temporaryRepo->merge('feature/payments');

        $temporaryRepo->createBranch('feature/active-work');
        $temporaryRepo->commitFile('active.txt', "in progress\n", 'Start active work');
        $temporaryRepo->writeFile('untracked.txt', "draft\n");

        $worktreePath = $temporaryRepo->addWorktree('feature/worktree-branch');

        expect($client->isRepository($temporaryRepo->path))->toBeTrue()
            ->and($client->getCurrentBranch($temporaryRepo->path))->toBe('feature/active-work')
            ->and($client->getDefaultBranch($temporaryRepo->path))->toBe('main')
            ->and($client->getRemoteUrl($temporaryRepo->path))->toBe('https://example.local/git-memory.git');

        $branches = collect($client->getBranches($temporaryRepo->path))->keyBy('name');
        expect($branches->has('main'))->toBeTrue()
            ->and($branches->has('feature/payments'))->toBeTrue()
            ->and($branches->has('feature/active-work'))->toBeTrue()
            ->and($branches->has('feature/worktree-branch'))->toBeTrue()
            ->and($branches->get('main')->isMerged)->toBeFalse()
            ->and($branches->get('feature/payments')->isMerged)->toBeTrue()
            ->and($branches->get('feature/active-work')->isMerged)->toBeFalse()
            ->and($branches->get('feature/active-work')->isCurrent)->toBeTrue();

        $commits = $client->getCommits($temporaryRepo->path, 'feature/payments', 10);
        expect($commits)->toHaveCount(2)
            ->and($commits[0]->hash)->toBe($featureHash)
            ->and($commits[0]->message)->toBe('Add payments stub')
            ->and($commits[1]->hash)->toBe($initialHash);

        $status = $client->getStatus($temporaryRepo->path);
        expect($status->currentBranch)->toBe('feature/active-work')
            ->and($status->isClean)->toBeFalse()
            ->and($status->untrackedFiles)->toContain('untracked.txt');

        $diff = $client->getDiff($temporaryRepo->path, $initialHash, $featureHash);
        expect($diff)->toContain('payments.txt')
            ->and($diff)->toContain('partial payments');

        $worktrees = $client->getWorktrees($temporaryRepo->path);
        expect($worktrees)->toHaveCount(2)
            ->and($worktrees[0]->isPrimary)->toBeTrue()
            ->and($worktrees[0]->branchName)->toBe('feature/active-work')
            ->and($worktrees[1]->isPrimary)->toBeFalse()
            ->and($worktrees[1]->branchName)->toBe('feature/worktree-branch')
            ->and(realpath($worktrees[1]->path))->toBe(realpath($worktreePath));
    } finally {
        $temporaryRepo->cleanup();
    }
});

it('rejects non-repositories and unsafe git references', function (): void {
    $emptyDirectory = TemporaryGitRepository::createEmptyDirectory();
    $temporaryRepo = TemporaryGitRepository::create('main');
    $client = new NativeGitClient;

    try {
        $temporaryRepo->commitFile('README.md', "hello\n", 'Initial commit');

        expect($client->isRepository($emptyDirectory))->toBeFalse();

        try {
            $client->getBranches($emptyDirectory);
            $this->fail('Expected GitException for non-repository directory.');
        } catch (GitException $exception) {
            expect($exception->errorCode)->toBe(GitErrorCode::NotARepository);
        }

        try {
            $client->getDiff($temporaryRepo->path, '--output=pwned', 'HEAD');
            $this->fail('Expected GitException for option-like reference.');
        } catch (GitException $exception) {
            expect($exception->errorCode)->toBe(GitErrorCode::InvalidReference);
        }
    } finally {
        $temporaryRepo->cleanup();
        TemporaryGitRepository::removeDirectory($emptyDirectory);
    }
});
