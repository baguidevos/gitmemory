<?php

use App\Domain\Repositories\Models\Repository;
use App\Jobs\CleanupOldGitEventsJob;
use App\Jobs\ScanRepositoryBranchesJob;
use App\Jobs\SyncRepositoryJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

$lightInterval = config('git-memory.sync.light_interval_minutes', 5);
$lightMinutes = is_numeric($lightInterval) ? max(1, (int) $lightInterval) : 5;

$fullInterval = config('git-memory.sync.full_interval_minutes', 60);
$fullMinutes = is_numeric($fullInterval) ? max(5, (int) $fullInterval) : 60;

Schedule::call(function (): void {
    Repository::query()
        ->where('is_available', true)
        ->pluck('id')
        ->each(static function (string $repositoryId): void {
            ScanRepositoryBranchesJob::dispatch($repositoryId, false);
        });
})
    ->name('git-memory:periodic-light-sync')
    ->cron(sprintf('*/%d * * * *', min(59, $lightMinutes)))
    ->withoutOverlapping();

Schedule::call(function (): void {
    Repository::query()
        ->pluck('id')
        ->each(static function (string $repositoryId): void {
            SyncRepositoryJob::dispatch($repositoryId);
        });
})
    ->name('git-memory:periodic-full-sync')
    ->cron($fullMinutes >= 60 ? '0 * * * *' : sprintf('*/%d * * * *', max(5, $fullMinutes)))
    ->withoutOverlapping();

Schedule::job(new CleanupOldGitEventsJob)
    ->name('git-memory:cleanup-old-events')
    ->daily()
    ->withoutOverlapping();

Schedule::command('git-memory:proposals:expire')
    ->hourly()
    ->withoutOverlapping();
