<?php

declare(strict_types=1);

use App\Domain\Projects\Models\Project;
use App\Domain\Repositories\Models\Repository;
use App\Infrastructure\Desktop\BinaryPathResolver;
use App\Infrastructure\Desktop\DesktopDependencyChecker;
use App\Infrastructure\Desktop\DesktopEnvironment;
use App\Infrastructure\Desktop\DesktopRuntimeManager;
use App\Infrastructure\Desktop\DesktopUpdateManager;
use App\Infrastructure\Git\Hooks\GitHookInstaller;
use App\Infrastructure\Process\ProcessLifecycleService;
use App\Livewire\Desktop\UpdateBanner;
use App\Livewire\Settings\SettingsIndex;
use App\Models\User;
use Livewire\Livewire;
use Native\Desktop\Events\AutoUpdater\UpdateAvailable;
use Native\Desktop\Events\AutoUpdater\UpdateDownloaded;
use Native\Desktop\Facades\AutoUpdater;
use Tests\Support\TemporaryGitRepository;

it('resolves separated storage and database paths in NativePHP Desktop mode', function (): void {
    $env = new DesktopEnvironment;

    expect($env->isNativeDesktop())->toBeFalse()
        ->and($env->storagePath())->toBe(storage_path());

    config()->set('nativephp-internal.running', true);
    config()->set('nativephp-internal.storage_path', 'C:\\Users\\Dev\\AppData\\Roaming\\Git Memory\\storage');
    config()->set('nativephp-internal.database_path', 'C:\\Users\\Dev\\AppData\\Roaming\\Git Memory\\database\\database.sqlite');

    expect($env->isNativeDesktop())->toBeTrue()
        ->and($env->storagePath())->toBe('C:\\Users\\Dev\\AppData\\Roaming\\Git Memory\\storage')
        ->and($env->databasePath())->toBe('C:\\Users\\Dev\\AppData\\Roaming\\Git Memory\\database\\database.sqlite');
});

it('detects available binaries and degrades cleanly when a configured binary is missing', function (): void {
    $resolver = new BinaryPathResolver;

    $git = $resolver->resolveGit();
    expect($git['available'])->toBeTrue()
        ->and($git['version'])->not->toBeNull();

    // Missing explicit path falls back cleanly or reports unavailable when nothing matches
    $missing = $resolver->resolveGit('C:\\non-existent-path\\definitely-not-git.exe');
    expect($missing)->toHaveKeys(['available', 'path', 'version', 'error']);
});

it('collects real runtime diagnostics and builds a sanitized report without secrets', function (): void {
    config()->set('git-memory.mcp.stdio_token', 'top-secret-mcp-token-999');

    $checker = app(DesktopDependencyChecker::class);
    $diagnostics = $checker->collectDiagnostics();

    expect($diagnostics)->toHaveKeys(['application', 'nativephp', 'php', 'sqlite', 'git', 'node', 'watcher', 'mcp', 'database', 'storage'])
        ->and($diagnostics['php']['available'])->toBeTrue()
        ->and($diagnostics['sqlite']['available'])->toBeTrue()
        ->and($diagnostics['sqlite']['fts5'])->toBeTrue();

    $report = $checker->buildSanitizedReportText();
    expect($report)
        ->toContain('Git Memory')
        ->toContain('SQLite')
        ->not->toContain('top-secret-mcp-token-999');
});

it('cleans up stale PID registrations on boot and shuts down cleanly', function (): void {
    $lifecycle = app(ProcessLifecycleService::class);
    $lifecycle->registerProcess('watcher-child', 999999);

    $runtime = app(DesktopRuntimeManager::class);
    $bootReport = $runtime->boot();

    expect($bootReport['cleaned_stale_services'])->toContain('watcher-child');

    $shutdownReport = $runtime->shutdown();
    expect($shutdownReport)->toHaveKey('stopped_services');
});

it('handles silent background updates and non-blocking restart banner via events and Livewire', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    event(new UpdateAvailable(
        version: '1.1.0',
        files: [],
        releaseDate: '2026-11-21',
    ));

    $manager = app(DesktopUpdateManager::class);
    expect($manager->currentState()['status'])->toBe('downloading')
        ->and($manager->currentState()['version'])->toBe('1.1.0');

    event(new UpdateDownloaded(
        downloadedFile: 'GitMemory-1.1.0-Setup.exe',
        version: '1.1.0',
        files: [],
        releaseDate: '2026-11-21',
    ));

    expect($manager->currentState()['status'])->toBe('ready');

    // Non-blocking banner displays ready update and allows deferring ("Plus tard")
    Livewire::test(UpdateBanner::class)
        ->assertSee('v1.1.0')
        ->assertSee('Redémarrer maintenant')
        ->call('dismiss')
        ->assertDontSee('Redémarrer maintenant');

    // Settings still allows triggering restart & install
    config()->set('nativephp-internal.running', true);
    AutoUpdater::shouldReceive('quitAndInstall')->once();

    Livewire::test(SettingsIndex::class)
        ->assertSee('Diagnostic Desktop')
        ->assertSee('Redémarrer et installer')
        ->call('installAndRestart');
});

it('propagates NativePHP database path into installed Git hook relay scripts when running in Desktop mode', function (): void {
    $tempRepo = TemporaryGitRepository::create();

    try {
        $project = Project::factory()->create();
        $repository = Repository::factory()->for($project)->create([
            'path' => $tempRepo->path,
            'normalized_path' => strtolower(str_replace('\\', '/', $tempRepo->path)),
        ]);

        config()->set('nativephp-internal.running', true);
        config()->set('nativephp-internal.database_path', 'C:/Users/Test/AppData/Roaming/Git Memory/database/database.sqlite');
        config()->set('nativephp-internal.storage_path', 'C:/Users/Test/AppData/Roaming/Git Memory/storage');

        $report = app(GitHookInstaller::class)->install($repository);
        $hookContent = (string) file_get_contents($report->hooksDirectory.DIRECTORY_SEPARATOR.'post-commit');

        expect($hookContent)
            ->toContain('NATIVEPHP_RUNNING=true')
            ->toContain('NATIVEPHP_DATABASE_PATH=')
            ->toContain('NATIVEPHP_STORAGE_PATH=');
    } finally {
        $tempRepo->cleanup();
    }
});
