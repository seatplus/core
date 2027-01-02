<?php

namespace Acme\ExamplePlugin;

use Acme\ExamplePlugin\Console\Uninstall;
use Illuminate\Support\ServiceProvider;
use Seatplus\Web\Services\Plugins\PluginRegistry;

class ExamplePluginServiceProvider extends ServiceProvider
{
    public function boot(PluginRegistry $plugins): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->loadJsonTranslationsFrom(__DIR__.'/../resources/lang');
        $this->commands([Uninstall::class]);

        $plugins->register(new ExamplePlugin);
    }
}
