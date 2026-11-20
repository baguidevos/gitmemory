<?php

declare(strict_types=1);

namespace App\Domain\Memory\Enums;

enum MemoryErrorCode: string
{
    case InvalidContent = 'MEMORY_INVALID_CONTENT';
    case MemoryAlreadyExists = 'MEMORY_ALREADY_EXISTS';
    case MemoryNotFound = 'MEMORY_NOT_FOUND';
    case VersionNotFound = 'MEMORY_VERSION_NOT_FOUND';
    case VersionConflict = 'MEMORY_VERSION_CONFLICT';
    case InvalidSearchQuery = 'MEMORY_INVALID_SEARCH_QUERY';
}
