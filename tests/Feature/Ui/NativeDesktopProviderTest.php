<?php

declare(strict_types=1);

use App\Providers\NativeAppServiceProvider;
use Illuminate\Support\Facades\Http;
use Native\Desktop\Client\Client;
use Native\Desktop\Facades\Menu;
use Native\Desktop\Facades\Window;
use Native\Desktop\Menu\MenuBuilder;
use Native\Desktop\Windows\Window as NativeWindow;

it('configures NativePHP Desktop main window, navigation menu, and php.ini directives', function (): void {
    Http::fake();
    Window::fake()->alwaysReturnWindows([new NativeWindow('main')]);

    $menuBuilder = Mockery::mock(MenuBuilder::class, [new Client])->makePartial();
    $menuBuilder->shouldReceive('create')->once();
    Menu::swap($menuBuilder);

    $provider = new NativeAppServiceProvider;
    $provider->boot();

    Window::assertOpened('main');

    expect($provider->phpIni())
        ->toHaveKey('memory_limit', '512M')
        ->toHaveKey('max_execution_time', '120');
});
