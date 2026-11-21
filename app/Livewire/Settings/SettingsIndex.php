<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Domain\Agents\Models\AgentConnection;
use App\Infrastructure\Desktop\DesktopDependencyChecker;
use App\Infrastructure\Desktop\DesktopUpdateManager;
use App\Livewire\Concerns\InteractsWithHumanActor;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Paramètres & Diagnostic')]
final class SettingsIndex extends Component
{
    use InteractsWithHumanActor;

    public bool $showDiagnosticReport = false;

    public function checkUpdates(DesktopUpdateManager $updateManager): void
    {
        $this->requireAuthenticatedHumanActor();

        if (! $updateManager->checkForUpdates()) {
            $this->notifyToast('La recherche automatique de mises à jour est active uniquement dans l’application Desktop packagée.', 'info');

            return;
        }

        $this->notifyToast('Recherche de mise à jour lancée en arrière-plan…', 'info');
    }

    public function installAndRestart(DesktopUpdateManager $updateManager): void
    {
        $this->requireAuthenticatedHumanActor();

        if (! $updateManager->installAndRestart()) {
            $this->notifyToast('Aucune mise à jour prête à être installée.', 'warning');

            return;
        }

        $this->notifyToast('Redémarrage en cours pour installer la mise à jour…', 'info');
    }

    public function toggleDiagnosticReport(): void
    {
        $this->showDiagnosticReport = ! $this->showDiagnosticReport;
    }

    public function render(
        DesktopDependencyChecker $dependencyChecker,
        DesktopUpdateManager $updateManager,
    ): View {
        $lastConnection = AgentConnection::query()
            ->orderByDesc('last_seen_at')
            ->first();

        return view('livewire.settings.settings-index', [
            'appName' => (string) config('app.name', 'Git Memory'),
            'diagnostics' => $dependencyChecker->collectDiagnostics(),
            'diagnosticReportText' => $dependencyChecker->buildSanitizedReportText(),
            'updateState' => $updateManager->currentState(),
            'gitConfig' => [
                'binary' => (string) config('git-memory.git.binary', 'git'),
                'timeout_seconds' => (int) config('git-memory.git.timeout_seconds', 15),
                'max_depth' => (int) config('git-memory.discovery.max_depth', 4),
                'light_sync_minutes' => (int) config('git-memory.sync.light_interval_minutes', 5),
                'full_sync_minutes' => (int) config('git-memory.sync.full_interval_minutes', 60),
                'watcher_engine' => (string) config('git-memory.watcher.engine', 'node'),
                'managed_hooks' => (array) config('git-memory.hooks.managed_hooks', []),
            ],
            'mcpConfig' => [
                'enabled' => (bool) config('git-memory.mcp.enabled', true),
                'http_path' => (string) config('git-memory.mcp.http_path', '/mcp'),
                'stdio_handle' => (string) config('git-memory.mcp.stdio_handle', 'git-memory'),
                'stdio_abilities' => (string) config('git-memory.mcp.stdio_abilities', 'read,write'),
                'stdio_token_configured' => config('git-memory.mcp.stdio_token') !== null && config('git-memory.mcp.stdio_token') !== '',
                'require_proposals_for_durable_writes' => (bool) config('git-memory.mcp.require_proposals_for_durable_writes', false),
            ],
            'proposalConfig' => [
                'default_ttl_hours' => (int) config('git-memory.proposals.default_ttl_hours', 72),
                'max_payload_bytes' => (int) config('git-memory.proposals.max_payload_bytes', 32768),
            ],
            'lastConnection' => $lastConnection,
            'agentsCount' => AgentConnection::query()->count(),
        ]);
    }
}
