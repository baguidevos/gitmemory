<?php

declare(strict_types=1);

namespace App\Domain\Proposals\Enums;

enum AiProposalType: string
{
    case BranchMemoryUpdate = 'branch_memory_update';
    case TaskCreate = 'task_create';
    case TaskUpdate = 'task_update';
    case NoteCreate = 'note_create';
    case NoteUpdate = 'note_update';
    case SessionSummaryUpdate = 'session_summary_update';
    case TechnicalDecision = 'technical_decision';
    case NextAction = 'next_action';

    public function expectedTargetType(): ProposalTargetType
    {
        return match ($this) {
            self::BranchMemoryUpdate,
            self::TaskCreate,
            self::NoteCreate,
            self::TechnicalDecision,
            self::NextAction => ProposalTargetType::Branch,
            self::TaskUpdate => ProposalTargetType::Task,
            self::NoteUpdate => ProposalTargetType::Note,
            self::SessionSummaryUpdate => ProposalTargetType::Session,
        };
    }
}
