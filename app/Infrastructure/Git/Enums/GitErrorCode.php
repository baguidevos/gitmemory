<?php

declare(strict_types=1);

namespace App\Infrastructure\Git\Enums;

enum GitErrorCode: string
{
    case InvalidPath = 'GIT_INVALID_PATH';
    case NotARepository = 'GIT_NOT_A_REPOSITORY';
    case InvalidReference = 'GIT_INVALID_REFERENCE';
    case CommandFailed = 'GIT_COMMAND_FAILED';
    case CommandTimeout = 'GIT_COMMAND_TIMEOUT';
}
