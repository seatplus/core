<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\BootProviders;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;
use Seatplus\Eveapi\Testing\TestDatabaseGuard;
use Seatplus\Eveapi\Testing\TestRedisPrefix;

abstract class TestCase extends BaseTestCase
{
    #[\Override]
    public function createApplication(): Application
    {
        $app = require Application::inferBasePath().'/bootstrap/app.php';

        // A provider that queried the database while booting would do so before setUp(), so the guard runs first.
        $app->beforeBootstrapping(BootProviders::class, fn (Application $app) => TestRedisPrefix::apply($app->make('config'), TestDatabaseGuard::check($app->make('config'))));
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // The assembled app has no Testbench factory-name guessing, so package
        // model factories (auth/eveapi/web) can't be resolved by Laravel's
        // default guessing. Map each seatplus model namespace to its package
        // factory namespace, for browser tests that use factories.
        Factory::guessFactoryNamesUsing(fn (string $model) => match (true) {
            Str::startsWith($model, 'Seatplus\\Auth') => 'Seatplus\\Auth\\Database\\Factories\\'.class_basename($model).'Factory',
            Str::startsWith($model, 'Seatplus\\Eveapi') => 'Seatplus\\Eveapi\\Database\\Factories\\'.class_basename($model).'Factory',
            Str::startsWith($model, 'Seatplus\\Web') => 'Seatplus\\Web\\Database\\Factories\\'.class_basename($model).'Factory',
            default => 'Database\\Factories\\'.class_basename($model).'Factory',
        });
    }
}
