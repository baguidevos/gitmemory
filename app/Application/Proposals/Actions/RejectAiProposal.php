<?php

declare(strict_types=1);

namespace App\Application\Proposals\Actions;

use App\Domain\Proposals\Enums\AiProposalStatus;
use App\Domain\Proposals\Exceptions\ProposalException;
use App\Domain\Proposals\Models\AiProposal;
use App\Domain\Proposals\Models\AiProposalEvent;
use App\Domain\Proposals\ValueObjects\ProposalActor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class RejectAiProposal
{
    public function execute(AiProposal $proposal, ProposalActor $actor, ?string $reason = null): AiProposal
    {
        if (! $actor->isHuman()) {
            throw ProposalException::unauthorized('Only an authorized human actor can reject a proposal.');
        }

        $fresh = AiProposal::query()->whereKey($proposal->id)->first();

        if ($fresh === null) {
            throw ProposalException::targetNotFound('proposal', $proposal->id);
        }

        if ($fresh->status !== AiProposalStatus::Pending) {
            throw ProposalException::alreadyReviewed($fresh->id, $fresh->status->value);
        }

        $normalizedReason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;

        return DB::transaction(function () use ($fresh, $actor, $normalizedReason): AiProposal {
            $now = CarbonImmutable::now();
            $updatedRows = AiProposal::query()
                ->whereKey($fresh->id)
                ->where('status', AiProposalStatus::Pending->value)
                ->update([
                    'status' => AiProposalStatus::Rejected->value,
                    'reviewed_at' => $now,
                    'reviewed_by' => $actor->identifier,
                    'rejection_reason' => $normalizedReason,
                    'updated_at' => $now,
                ]);

            if ($updatedRows === 0) {
                $currentStatus = AiProposal::query()->whereKey($fresh->id)->value('status');

                throw ProposalException::alreadyReviewed($fresh->id, is_string($currentStatus) ? $currentStatus : 'unknown');
            }

            AiProposalEvent::query()->create([
                'ai_proposal_id' => $fresh->id,
                'event_type' => 'rejected',
                'actor_type' => $actor->type,
                'actor_id' => $actor->identifier,
                'metadata' => $normalizedReason !== null ? ['reason' => $normalizedReason] : null,
                'created_at' => $now,
            ]);

            return $fresh->refresh()->load('events');
        });
    }
}
