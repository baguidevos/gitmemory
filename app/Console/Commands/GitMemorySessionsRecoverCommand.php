<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\Sessions\Services\SessionRecoveryService;
use Illuminate\Console\Command;

final class GitMemorySessionsRecoverCommand extends Command
{
    protected $signature = 'git-memory:sessions:recover
        {--stale-minutes= : Override inactivity threshold in minutes before marking active sessions interrupted}
        {--dry-run : Report potentially abandoned active sessions without modifying them}';

    protected $description = 'Safely detect and recover stale active development sessions after unexpected shutdowns.';

    public function handle(SessionRecoveryService $recoveryService): int
    {
        $staleOption = $this->option('stale-minutes');
        $staleAfterMinutes = is_numeric($staleOption) ? max(1, (int) $staleOption) : null;
        $dryRun = (bool) $this->option('dry-run');

        $report = $recoveryService->recoverStaleSessions(
            staleAfterMinutes: $staleAfterMinutes,
            dryRun: $dryRun,
        );

        $count = count($report->interruptedSessionIds);

        if ($dryRun) {
            $this->info(sprintf(
                '[Dry Run] Inspected %d active session(s); %d would be marked interrupted.',
                $report->inspectedActiveCount,
                $count,
            ));

            return self::SUCCESS;
        }

        $this->info(sprintf(
            'Inspected %d active session(s); %d marked as interrupted.',
            $report->inspectedActiveCount,
            $count,
        ));

        return self::SUCCESS;
    }
}
