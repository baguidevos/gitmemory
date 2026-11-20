<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\Proposals\Actions\ExpireAiProposals;
use Illuminate\Console\Command;

final class GitMemoryProposalsExpireCommand extends Command
{
    protected $signature = 'git-memory:proposals:expire';

    protected $description = 'Mark pending AI proposals past their expires_at timestamp as expired.';

    public function handle(ExpireAiProposals $expireAiProposals): int
    {
        $expiredCount = $expireAiProposals->execute();

        $this->info(sprintf('Expired %d pending proposal(s).', $expiredCount));

        return self::SUCCESS;
    }
}
