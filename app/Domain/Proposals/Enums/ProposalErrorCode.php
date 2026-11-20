<?php

declare(strict_types=1);

namespace App\Domain\Proposals\Enums;

enum ProposalErrorCode: string
{
    case NotFound = 'PROPOSAL_NOT_FOUND';
    case PayloadInvalid = 'PROPOSAL_PAYLOAD_INVALID';
    case TargetNotFound = 'PROPOSAL_TARGET_NOT_FOUND';
    case AlreadyReviewed = 'PROPOSAL_ALREADY_REVIEWED';
    case Expired = 'PROPOSAL_EXPIRED';
    case NotApproved = 'PROPOSAL_NOT_APPROVED';
    case AlreadyApplied = 'PROPOSAL_ALREADY_APPLIED';
    case Conflict = 'PROPOSAL_CONFLICT';
    case Unauthorized = 'PROPOSAL_UNAUTHORIZED';
    case ApplicationFailed = 'PROPOSAL_APPLICATION_FAILED';
}
