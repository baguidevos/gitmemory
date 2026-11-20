<?php

declare(strict_types=1);

namespace App\Domain\Memory\Exceptions;

use App\Domain\Memory\Enums\MemoryErrorCode;
use RuntimeException;
use Throwable;

final class MemoryException extends RuntimeException
{
    /**
     * @param  array<string, scalar|null>  $context
     */
    public function __construct(
        public readonly MemoryErrorCode $errorCode,
        string $message,
        public readonly array $context = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function invalidContent(string $reason, ?string $field = null): self
    {
        return new self(
            errorCode: MemoryErrorCode::InvalidContent,
            message: $reason,
            context: ['field' => $field],
        );
    }

    public static function memoryAlreadyExists(string $branchId): self
    {
        return new self(
            errorCode: MemoryErrorCode::MemoryAlreadyExists,
            message: sprintf('Branch "%s" already has an initialized memory.', $branchId),
            context: ['branch_id' => $branchId],
        );
    }

    public static function memoryNotFound(string $branchId): self
    {
        return new self(
            errorCode: MemoryErrorCode::MemoryNotFound,
            message: sprintf('Branch "%s" does not have any memory versions yet.', $branchId),
            context: ['branch_id' => $branchId],
        );
    }

    public static function versionNotFound(string $branchId, int $version): self
    {
        return new self(
            errorCode: MemoryErrorCode::VersionNotFound,
            message: sprintf('Memory version %d was not found for branch "%s".', $version, $branchId),
            context: ['branch_id' => $branchId, 'version' => $version],
        );
    }

    public static function versionConflict(string $branchId, int $expectedVersion, int $actualVersion, ?Throwable $previous = null): self
    {
        return new self(
            errorCode: MemoryErrorCode::VersionConflict,
            message: sprintf(
                'Memory version conflict on branch "%s": expected version %d, found version %d.',
                $branchId,
                $expectedVersion,
                $actualVersion,
            ),
            context: [
                'branch_id' => $branchId,
                'expected_version' => $expectedVersion,
                'actual_version' => $actualVersion,
            ],
            previous: $previous,
        );
    }

    public static function invalidSearchQuery(string $reason): self
    {
        return new self(
            errorCode: MemoryErrorCode::InvalidSearchQuery,
            message: $reason,
        );
    }
}
