<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\Proposals\Actions\RejectAiProposal;
use App\Domain\Proposals\Exceptions\ProposalException;
use App\Domain\Proposals\Models\AiProposal;
use App\Domain\Proposals\ValueObjects\ProposalActor;
use Illuminate\Console\Command;

final class GitMemoryProposalsRejectCommand extends Command
{
    protected $signature = 'git-memory:proposals:reject
        {proposal : Proposal UUID}
        {--reason= : Optional rejection reason}
        {--yes : Skip interactive confirmation}';

    protected $description = 'Reject a pending AI proposal as the local human developer.';

    public function handle(RejectAiProposal $rejectAiProposal): int
    {
        $proposalId = $this->argument('proposal');

        if ($proposalId === '') {
            $this->error('Proposal UUID is required.');

            return self::FAILURE;
        }

        $proposal = AiProposal::query()->whereKey($proposalId)->first();

        if ($proposal === null) {
            $this->error(sprintf('Proposal "%s" was not found.', $proposalId));

            return self::FAILURE;
        }

        if (! (bool) $this->option('yes') && ! $this->confirm(sprintf('Reject proposal "%s"?', $proposal->title))) {
            $this->info('Rejection cancelled.');

            return self::SUCCESS;
        }

        $reasonOption = $this->option('reason');
        $reason = is_string($reasonOption) && trim($reasonOption) !== '' ? trim($reasonOption) : null;

        try {
            $rejected = $rejectAiProposal->execute(
                proposal: $proposal,
                actor: ProposalActor::human('local-cli:'.get_current_user()),
                reason: $reason,
            );
            $this->info(sprintf('Proposal %s rejected (status: %s).', $rejected->id, $rejected->status->value));
        } catch (ProposalException $exception) {
            $this->error(sprintf('[%s] %s', $exception->errorCode->value, $exception->getMessage()));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
