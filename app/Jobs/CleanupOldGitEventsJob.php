<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Events\Models\GitEvent;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class CleanupOldGitEventsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 60;

    public function __construct(
        public readonly ?int $retentionDays = null,
    ) {}

    public function handle(): void
    {
        $configuredDays = config('git-memory.events.retention_days', 30);
        $days = $this->retentionDays ?? (is_numeric($configuredDays) ? (int) $configuredDays : 30);

        if ($days < 1) {
            return;
        }

        $cutoff = CarbonImmutable::now()->subDays($days);

        GitEvent::query()
            ->whereNotNull('processed_at')
            ->where('processed_at', '<', $cutoff)
            ->delete();
    }
}
