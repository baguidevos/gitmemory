<?php

declare(strict_types=1);

namespace App\Domain\Sessions\Enums;

enum SessionErrorCode: string
{
    case ActiveSessionExists = 'SESSION_ACTIVE_ALREADY_EXISTS';
    case InvalidTransition = 'SESSION_INVALID_TRANSITION';
    case InvalidWorktree = 'SESSION_INVALID_WORKTREE';
    case InvalidSummary = 'SESSION_INVALID_SUMMARY';
}
