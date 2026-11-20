<?php

declare(strict_types=1);

namespace App\Infrastructure\Filesystem;

use App\Infrastructure\Git\Enums\GitErrorCode;
use App\Infrastructure\Git\Exceptions\GitException;

final class PathNormalizer
{
    public static function normalize(string $path, ?bool $caseInsensitive = null): string
    {
        $trimmed = trim($path);

        if ($trimmed === '' || str_contains($trimmed, "\0")) {
            throw GitException::invalidPath($path, 'Path must be a non-empty string without null bytes.');
        }

        $unified = str_replace('\\', '/', $trimmed);
        $collapsed = preg_replace('#(?<!:)/{2,}#', '/', $unified) ?? $unified;

        if (strlen($collapsed) > 1 && ! preg_match('#^[A-Za-z]:/$#', $collapsed)) {
            $collapsed = rtrim($collapsed, '/');
        }

        $shouldLowercase = $caseInsensitive ?? (PHP_OS_FAMILY === 'Windows');

        return $shouldLowercase ? strtolower($collapsed) : $collapsed;
    }

    public static function resolveExistingDirectory(string $path): string
    {
        $trimmed = trim($path);

        if ($trimmed === '' || str_contains($trimmed, "\0")) {
            throw GitException::invalidPath($path, 'Directory path is empty or contains invalid characters.');
        }

        $resolved = realpath($trimmed);

        if ($resolved === false || ! is_dir($resolved)) {
            throw new GitException(
                errorCode: GitErrorCode::InvalidPath,
                message: sprintf('Directory does not exist: %s', $trimmed),
                context: ['path' => $trimmed],
            );
        }

        return $resolved;
    }
}
