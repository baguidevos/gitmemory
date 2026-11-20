<?php

declare(strict_types=1);

namespace App\Domain\Proposals\Exceptions;

use App\Domain\Proposals\Enums\ProposalErrorCode;
use RuntimeException;
use Throwable;

final class ProposalException extends RuntimeException
{
    /**
     * @param  array<string, scalar|null>  $context
     */
    public function __construct(
        public readonly ProposalErrorCode $errorCode,
        string $message,
        public readonly array $context = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function payloadInvalid(string $reason): self
    {
        return new self(ProposalErrorCode::PayloadInvalid, $reason);
    }

    public static function targetNotFound(string $targetType, string $targetId): self
    {
        return new self(
            ProposalErrorCode::TargetNotFound,
            sprintf('Proposal target %s "%s" was not found.', $targetType, $targetId),
            ['target_type' => $targetType, 'target_id' => $targetId],
        );
    }

    public static function alreadyReviewed(string $proposalId, string $status): self
    {
        return new self(
            ProposalErrorCode::AlreadyReviewed,
            sprintf('Proposal "%s" cannot be reviewed because its status is "%s".', $proposalId, $status),
            ['proposal_id' => $proposalId, 'status' => $status],
        );
    }

    public static function expired(string $proposalId): self
    {
        return new self(
            ProposalErrorCode::Expired,
            sprintf('Proposal "%s" has expired and can no longer be approved or applied.', $proposalId),
            ['proposal_id' => $proposalId],
        );
    }

    public static function notApproved(string $proposalId, string $status): self
    {
        return new self(
            ProposalErrorCode::NotApproved,
            sprintf('Proposal "%s" must be approved before application (current status: "%s").', $proposalId, $status),
            ['proposal_id' => $proposalId, 'status' => $status],
        );
    }

    public static function alreadyApplied(string $proposalId): self
    {
        return new self(
            ProposalErrorCode::AlreadyApplied,
            sprintf('Proposal "%s" has already been applied.', $proposalId),
            ['proposal_id' => $proposalId],
        );
    }

    public static function conflict(string $proposalId, string $reason): self
    {
        return new self(
            ProposalErrorCode::Conflict,
            $reason,
            ['proposal_id' => $proposalId],
        );
    }

    public static function unauthorized(string $reason): self
    {
        return new self(ProposalErrorCode::Unauthorized, $reason);
    }

    public static function applicationFailed(string $proposalId, string $reason, ?Throwable $previous = null): self
    {
        return new self(
            ProposalErrorCode::ApplicationFailed,
            $reason,
            ['proposal_id' => $proposalId],
            $previous,
        );
    }
}
