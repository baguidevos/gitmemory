<?php

declare(strict_types=1);

namespace App\Application\Proposals\Actions;

use App\Domain\Proposals\Enums\AiProposalStatus;
use App\Domain\Proposals\Models\AiProposal;
use App\Domain\Proposals\Models\AiProposalEvent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class ExpireAiProposals
{
    public function execute(?CarbonImmutable $referenceTime = null): int
    {
        $now = $referenceTime ?? CarbonImmutable::now();

        $expiredProposals = AiProposal::query()
            ->where('status', AiProposalStatus::Pending->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $now)
            ->get();

        $expiredCount = 0;

        foreach ($expiredProposals as $proposal) {
            DB::transaction(function () use ($proposal, $now, &$expiredCount): void {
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
                        'actor_id' => 'proposal-expiration',
                        'created_at' => $now,
                    ]);
                    $expiredCount++;
                }
            });
        }

        return $expiredCount;
    }
}
