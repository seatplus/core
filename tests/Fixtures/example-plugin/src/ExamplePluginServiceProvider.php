<?php

namespace Acme\ExamplePlugin;

use Acme\ExamplePlugin\Console\Uninstall;
use Illuminate\Support\ServiceProvider;
use Seatplus\Web\Services\Sidebar\Sidebar;

class ExamplePluginServiceProvider extends ServiceProvider
{
    public function boot(Sidebar $sidebar): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadJsonTranslationsFrom(__DIR__.'/../resources/lang');
        $this->commands([Uninstall::class]);

        $sidebar->add(
            category: 'corporation',
            name: 'Example',
            route: 'example-plugin.index',
            icon: 'PuzzlePieceIcon',
            permission: 'view example plugin',
        );
    }
}
