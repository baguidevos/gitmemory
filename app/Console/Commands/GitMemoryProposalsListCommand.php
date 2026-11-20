<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Proposals\Enums\AiProposalStatus;
use App\Domain\Proposals\Enums\AiProposalType;
use App\Domain\Proposals\Models\AiProposal;
use Illuminate\Console\Command;

final class GitMemoryProposalsListCommand extends Command
{
    protected $signature = 'git-memory:proposals:list
        {--status= : Filter by proposal status (pending, approved, rejected, applied, expired, superseded, failed)}
        {--type= : Filter by proposal type}
        {--limit=25 : Maximum number of proposals to display}';

    protected $description = 'List AI proposals awaiting or having undergone human review.';

    public function handle(): int
    {
        $query = AiProposal::query()->orderByDesc('created_at');

        $statusOption = $this->option('status');

        if (is_string($statusOption) && $statusOption !== '') {
            if (AiProposalStatus::tryFrom($statusOption) === null) {
                $this->error(sprintf('Invalid status "%s".', $statusOption));

                return self::FAILURE;
            }

            $query->where('status', $statusOption);
        }

        $typeOption = $this->option('type');

        if (is_string($typeOption) && $typeOption !== '') {
            if (AiProposalType::tryFrom($typeOption) === null) {
                $this->error(sprintf('Invalid proposal type "%s".', $typeOption));

                return self::FAILURE;
            }

            $query->where('proposal_type', $typeOption);
        }

        $limitOption = $this->option('limit');
        $limit = is_numeric($limitOption) ? max(1, min(100, (int) $limitOption)) : 25;

        $proposals = $query->limit($limit)->get();

        if ($proposals->isEmpty()) {
            $this->info('No AI proposals found matching the given criteria.');

            return self::SUCCESS;
        }

        $rows = $proposals->map(static fn (AiProposal $proposal): array => [
            $proposal->id,
            $proposal->status->value,
            $proposal->proposal_type->value,
            $proposal->target_type->value,
            $proposal->title,
            $proposal->created_at->toDateTimeString(),
        ])->all();

        $this->table(['ID', 'Status', 'Type', 'Target', 'Title', 'Created At'], $rows);

        return self::SUCCESS;
    }
}
