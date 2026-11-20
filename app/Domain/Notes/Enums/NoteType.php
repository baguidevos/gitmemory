<?php

declare(strict_types=1);

namespace App\Domain\Notes\Enums;

enum NoteType: string
{
    case Observation = 'observation';
    case TechnicalDecision = 'technical_decision';
    case Problem = 'problem';
    case Solution = 'solution';
    case Reminder = 'reminder';
    case General = 'general';
}
