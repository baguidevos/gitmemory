<?php

declare(strict_types=1);

namespace App\Domain\Memory\Enums;

enum SearchEntityType: string
{
    case Memory = 'memory';
    case Note = 'note';
    case Task = 'task';
}
