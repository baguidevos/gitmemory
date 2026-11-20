<?php

declare(strict_types=1);

namespace App\Application\Proposals\Actions;

use App\Application\Proposals\Services\ProposalTargetInspector;
use App\Domain\Proposals\Enums\AiProposalStatus;
use App\Domain\Proposals\Exceptions\ProposalException;
use App\Domain\Proposals\Models\AiProposal;
use App\Domain\Proposals\Models\AiProposalEvent;
use App\Domain\Proposals\ValueObjects\ProposalActor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class ApproveAiProposal
{
    public function __construct(
        private readonly ProposalTargetInspector $targetInspector,
        private readonly SupersedeAiProposal $supersedeProposal,
    ) {}

    public function execute(AiProposal $proposal, ProposalActor $actor): AiProposal
    {
        if (! $actor->isHuman()) {
            throw ProposalException::unauthorized('Only an authorized human actor can approve a proposal.');
        }

        $fresh = AiProposal::query()->whereKey($proposal->id)->first();

        if ($fresh === null) {
            throw ProposalException::targetNotFound('proposal', $proposal->id);
        }

        if ($fresh->status !== AiProposalStatus::Pending) {
            throw ProposalException::alreadyReviewed($fresh->id, $fresh->status->value);
        }

        if ($fresh->isExpired()) {
            $this->markExpired($fresh);

            throw ProposalException::expired($fresh->id);
        }

        $obsolescenceReason = $this->targetInspector->detectObsolescenceReason($fresh);

        if ($obsolescenceReason !== null) {
            $this->supersedeProposal->execute($fresh, $obsolescenceReason, $actor);

            throw ProposalException::conflict($fresh->id, $obsolescenceReason);
        }

        return DB::transaction(function () use ($fresh, $actor): AiProposal {
            $now = CarbonImmutable::now();
            $updatedRows = AiProposal::query()
                ->whereKey($fresh->id)
                ->where('status', AiProposalStatus::Pending->value)
                ->update([
                    'status' => AiProposalStatus::Approved->value,
                    'reviewed_at' => $now,
                    'reviewed_by' => $actor->identifier,
                    'updated_at' => $now,
                ]);

            if ($updatedRows === 0) {
                $currentStatus = AiProposal::query()->whereKey($fresh->id)->value('status');

                throw ProposalException::alreadyReviewed($fresh->id, is_string($currentStatus) ? $currentStatus : 'unknown');
            }

            AiProposalEvent::query()->create([
                'ai_proposal_id' => $fresh->id,
                'event_type' => 'approved',
                'actor_type' => $actor->type,
                'actor_id' => $actor->identifier,
                'created_at' => $now,
            ]);

            return $fresh->refresh()->load('events');
        });
    }

    private function markExpired(AiProposal $proposal): void
    {
        DB::transaction(function () use ($proposal): void {
            $now = CarbonImmutable::now();
            $updatedRows = AiProposal::query()
                ->whereKey($proposal->id)
                ->where('status', AiProposalStatus::Pending->value)
                ->update([
                    'status' => AiProposalStatus::Expired->value,
                    'updated_at' => $now,
                ]);

            if ($updatedRows > 0) {
                AiProposalEvent::query()->create([
                    'ai_proposal_id' => $proposal->id,
                    'event_type' => 'expired',
                    'actor_type' => 'system',
                    'actor_id' => 'expiration-guard',
                    'created_at' => $now,
                ]);
            }
        });
    }
}
