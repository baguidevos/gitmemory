<?php

declare(strict_types=1);

namespace App\Infrastructure\Git\Exceptions;

use App\Infrastructure\Git\Enums\GitErrorCode;
use RuntimeException;
use Throwable;

final class GitException extends RuntimeException
{
    /**
     * @param  array<string, scalar|null>  $context
     */
    public function __construct(
        public readonly GitErrorCode $errorCode,
        string $message,
        public readonly array $context = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function invalidPath(string $path, string $reason): self
    {
        return new self(
            errorCode: GitErrorCode::InvalidPath,
            message: $reason,
            context: ['path' => $path],
        );
    }

    public static function notARepository(string $path): self
    {
        return new self(
            errorCode: GitErrorCode::NotARepository,
            message: sprintf('Path is not a Git repository: %s', $path),
            context: ['path' => $path],
        );
    }

    public static function invalidReference(string $reference): self
    {
        return new self(
            errorCode: GitErrorCode::InvalidReference,
            message: sprintf('Invalid Git reference provided: %s', $reference),
            context: ['reference' => $reference],
        );
    }
}
