<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\Proposals\Actions\ApplyAiProposal;
use App\Domain\Proposals\Exceptions\ProposalException;
use App\Domain\Proposals\Models\AiProposal;
use App\Domain\Proposals\ValueObjects\ProposalActor;
use Illuminate\Console\Command;

final class GitMemoryProposalsApplyCommand extends Command
{
    protected $signature = 'git-memory:proposals:apply
        {proposal : Proposal UUID}
        {--yes : Skip interactive confirmation}';

    protected $description = 'Apply an already approved AI proposal as the local human developer.';

    public function handle(ApplyAiProposal $applyAiProposal): int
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

        if (! (bool) $this->option('yes') && ! $this->confirm(sprintf('Apply approved proposal "%s"?', $proposal->title))) {
            $this->info('Application cancelled.');

            return self::SUCCESS;
        }

        try {
            $applied = $applyAiProposal->execute(
                proposal: $proposal,
                actor: ProposalActor::human('local-cli:'.get_current_user()),
            );
            $this->info(sprintf('Proposal %s applied (status: %s).', $applied->id, $applied->status->value));
        } catch (ProposalException $exception) {
            $this->error(sprintf('[%s] %s', $exception->errorCode->value, $exception->getMessage()));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
