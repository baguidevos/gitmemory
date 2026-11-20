<?php

declare(strict_types=1);

namespace App\Domain\Sessions\Exceptions;

use App\Domain\Sessions\Enums\SessionErrorCode;
use App\Domain\Sessions\Enums\SessionStatus;
use RuntimeException;
use Throwable;

final class SessionException extends RuntimeException
{
    /**
     * @param  array<string, scalar|null>  $context
     */
    public function __construct(
        public readonly SessionErrorCode $errorCode,
        string $message,
        public readonly array $context = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function activeSessionAlreadyExists(string $worktreeId, ?Throwable $previous = null): self
    {
        return new self(
            errorCode: SessionErrorCode::ActiveSessionExists,
            message: sprintf('Worktree "%s" already has an active development session.', $worktreeId),
            context: ['worktree_id' => $worktreeId],
            previous: $previous,
        );
    }

    public static function invalidTransition(string $sessionId, SessionStatus $from, SessionStatus $to): self
    {
        return new self(
            errorCode: SessionErrorCode::InvalidTransition,
            message: sprintf(
                'Cannot transition session "%s" from "%s" to "%s".',
                $sessionId,
                $from->value,
                $to->value,
            ),
            context: [
                'session_id' => $sessionId,
                'from' => $from->value,
                'to' => $to->value,
            ],
        );
    }

    public static function invalidWorktree(string $worktreeId, string $reason): self
    {
        return new self(
            errorCode: SessionErrorCode::InvalidWorktree,
            message: $reason,
            context: ['worktree_id' => $worktreeId],
        );
    }

    public static function invalidSummary(string $reason): self
    {
        return new self(
            errorCode: SessionErrorCode::InvalidSummary,
            message: $reason,
        );
    }
}
