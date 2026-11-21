<?php

declare(strict_types=1);

namespace App\Livewire\Desktop;

use App\Infrastructure\Desktop\DesktopUpdateManager;
use App\Livewire\Concerns\InteractsWithHumanActor;
use Illuminate\View\View;
use Livewire\Component;

final class UpdateBanner extends Component
{
    use InteractsWithHumanActor;

    public function installAndRestart(DesktopUpdateManager $updateManager): void
    {
        $this->requireAuthenticatedHumanActor();

        if (! $updateManager->installAndRestart()) {
            $this->notifyToast('Aucune mise à jour prête à être installée.', 'warning');

            return;
        }

        $this->notifyToast('Redémarrage en cours pour appliquer la mise à jour…', 'info');
    }

    public function dismiss(DesktopUpdateManager $updateManager): void
    {
        $updateManager->dismissRestartBanner();
    }

    public function render(DesktopUpdateManager $updateManager): View
    {
        return view('livewire.desktop.update-banner', [
            'updateState' => $updateManager->currentState(),
        ]);
    }
}
