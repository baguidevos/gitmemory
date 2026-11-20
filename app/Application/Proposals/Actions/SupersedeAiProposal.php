<?php

declare(strict_types=1);

namespace App\Application\Proposals\Actions;

use App\Domain\Proposals\Enums\AiProposalStatus;
use App\Domain\Proposals\Models\AiProposal;
use App\Domain\Proposals\Models\AiProposalEvent;
use App\Domain\Proposals\ValueObjects\ProposalActor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class SupersedeAiProposal
{
    public function execute(AiProposal $proposal, string $reason, ?ProposalActor $actor = null): AiProposal
    {
        $resolvedActor = $actor ?? ProposalActor::system();

        return DB::transaction(function () use ($proposal, $reason, $resolvedActor): AiProposal {
            $updatedRows = AiProposal::query()
                ->whereKey($proposal->id)
                ->whereIn('status', [AiProposalStatus::Pending->value, AiProposalStatus::Approved->value])
                ->update([
                    'status' => AiProposalStatus::Superseded->value,
                    'application_error_code' => 'PROPOSAL_CONFLICT',
                    'application_error_message' => $reason,
                    'updated_at' => CarbonImmutable::now(),
                ]);

            if ($updatedRows > 0) {
                AiProposalEvent::query()->create([
                    'ai_proposal_id' => $proposal->id,
                    'event_type' => 'superseded',
                    'actor_type' => $resolvedActor->type,
                    'actor_id' => $resolvedActor->identifier,
                    'metadata' => ['reason' => $reason],
                    'created_at' => CarbonImmutable::now(),
                ]);
            }

            return $proposal->refresh();
        });
    }
}
