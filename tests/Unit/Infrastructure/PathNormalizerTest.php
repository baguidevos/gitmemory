<?php

declare(strict_types=1);

use App\Infrastructure\Filesystem\PathNormalizer;
use App\Infrastructure\Git\Enums\GitErrorCode;
use App\Infrastructure\Git\Exceptions\GitException;

it('normalizes separators, duplicate slashes, and trailing slashes', function (): void {
    expect(PathNormalizer::normalize('C:\\Users\\Dev\\Project\\', caseInsensitive: true))
        ->toBe('c:/users/dev/project');

    expect(PathNormalizer::normalize('/home/dev//repo///', caseInsensitive: false))
        ->toBe('/home/dev/repo');

    expect(PathNormalizer::normalize('/', caseInsensitive: false))
        ->toBe('/');
});

it('rejects empty paths and null bytes', function (): void {
    expect(fn (): string => PathNormalizer::normalize('   '))
        ->toThrow(GitException::class);

    try {
        PathNormalizer::normalize("/tmp/bad\0path");
        $this->fail('Expected GitException was not thrown.');
    } catch (GitException $exception) {
        expect($exception->errorCode)->toBe(GitErrorCode::InvalidPath);
    }
});

it('rejects non-existent directories during resolution', function (): void {
    try {
        PathNormalizer::resolveExistingDirectory('/path/that/does/not/exist/git-memory-99999');
        $this->fail('Expected GitException was not thrown.');
    } catch (GitException $exception) {
        expect($exception->errorCode)->toBe(GitErrorCode::InvalidPath);
    }
});
