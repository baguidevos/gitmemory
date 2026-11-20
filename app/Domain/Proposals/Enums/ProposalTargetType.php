<?php

declare(strict_types=1);

namespace App\Domain\Proposals\Enums;

enum ProposalTargetType: string
{
    case Branch = 'branch';
    case Task = 'task';
    case Note = 'note';
    case Session = 'session';
}
