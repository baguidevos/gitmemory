<?php

declare(strict_types=1);

namespace App\Domain\Proposals\Enums;

enum AiProposalStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Applied = 'applied';
    case Expired = 'expired';
    case Superseded = 'superseded';
    case Failed = 'failed';

    public function canTransitionTo(self $next): bool
    {
        return match ($this) {
            self::Pending => in_array($next, [self::Approved, self::Rejected, self::Expired, self::Superseded], true),
            self::Approved => in_array($next, [self::Applied, self::Superseded, self::Failed], true),
            self::Rejected, self::Applied, self::Expired, self::Superseded, self::Failed => false,
        };
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Rejected, self::Applied, self::Expired, self::Superseded, self::Failed], true);
    }
}
