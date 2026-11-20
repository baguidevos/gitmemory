<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\Proposals\Actions\ApplyAiProposal;
use App\Application\Proposals\Actions\ApproveAiProposal;
use App\Domain\Proposals\Exceptions\ProposalException;
use App\Domain\Proposals\Models\AiProposal;
use App\Domain\Proposals\ValueObjects\ProposalActor;
use Illuminate\Console\Command;

final class GitMemoryProposalsApproveCommand extends Command
{
    protected $signature = 'git-memory:proposals:approve
        {proposal : Proposal UUID}
        {--apply : Immediately apply the proposal after approval}
        {--yes : Skip interactive confirmation}';

    protected $description = 'Approve a pending AI proposal as the local human developer.';

    public function handle(ApproveAiProposal $approveAiProposal, ApplyAiProposal $applyAiProposal): int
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

        if (! (bool) $this->option('yes') && ! $this->confirm(sprintf('Approve proposal "%s" (%s)?', $proposal->title, $proposal->proposal_type->value))) {
            $this->info('Approval cancelled.');

            return self::SUCCESS;
        }

        $actor = ProposalActor::human('local-cli:'.get_current_user());

        try {
            $approved = $approveAiProposal->execute($proposal, $actor);
            $this->info(sprintf('Proposal %s approved (status: %s).', $approved->id, $approved->status->value));

            if ((bool) $this->option('apply')) {
                $applied = $applyAiProposal->execute($approved, $actor);
                $this->info(sprintf('Proposal %s applied (status: %s).', $applied->id, $applied->status->value));
            }
        } catch (ProposalException $exception) {
            $this->error(sprintf('[%s] %s', $exception->errorCode->value, $exception->getMessage()));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
