<?php

declare(strict_types=1);

namespace App\Providers;

use App\Infrastructure\Desktop\DesktopRuntimeManager;
use App\Infrastructure\Desktop\DesktopUpdateManager;
use Native\Desktop\Contracts\ProvidesPhpIni;
use Native\Desktop\Facades\Menu;
use Native\Desktop\Facades\Window;

final class NativeAppServiceProvider implements ProvidesPhpIni
{
    public function boot(): void
    {
        app(DesktopRuntimeManager::class)->boot();

        Menu::create(
            Menu::app(),
            Menu::make(
                Menu::route('dashboard', 'Dashboard', 'CmdOrCtrl+1'),
                Menu::route('projects.index', 'Projets', 'CmdOrCtrl+2'),
                Menu::route('search.index', 'Recherche', 'CmdOrCtrl+K'),
                Menu::route('sessions.index', 'Sessions', 'CmdOrCtrl+3'),
                Menu::route('proposals.index', 'Propositions IA', 'CmdOrCtrl+4'),
                Menu::separator(),
                Menu::route('settings.index', 'Paramètres', 'CmdOrCtrl+,'),
            )->label('Navigation'),
            Menu::edit(),
            Menu::view(),
            Menu::window(),
        );

        Window::open('main')
            ->title('Git Memory')
            ->route('dashboard')
            ->width(1360)
            ->height(860)
            ->minWidth(960)
            ->minHeight(640)
            ->rememberState();

        // Non-blocking silent background update check (auto-downloads when available).
        app(DesktopUpdateManager::class)->checkForUpdates();
    }

    /**
     * @return array<string, string>
     */
    public function phpIni(): array
    {
        return [
            'memory_limit' => '512M',
            'max_execution_time' => '120',
        ];
    }
}
