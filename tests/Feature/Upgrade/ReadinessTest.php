<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    $this->suiteDatabase = config('database.connections.pgsql.database');
    createUpgradeDatabase();
    useDatabase(upgradeDatabase());
    useImage('5.2.0');
});

afterEach(function () {
    dropUpgradeDatabase();
});

function expectNotReady(): TestResponse
{
    Exceptions::fake();
    $response = test()->get('/up')->assertStatus(500);
    Exceptions::assertNothingReported();

    return $response;
}

it('is ready once the upgrade is recorded, without needing more than two queries', function () {
    expectNotReady();
    $this->artisan('seatplus:upgrade', ['--force' => true])->assertExitCode(0);

    DB::enableQueryLog();
    $this->get('/up')->assertOk();

    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(2);
});

it('is not ready for another release or a pending migration and names no reason', function (string $version, ?string $migrations) {
    $this->artisan('seatplus:upgrade', ['--force' => true])->assertExitCode(0);
    useImage($version, $migrations);

    expectNotReady()->assertDontSee('5.2.0')->assertDontSee('5.3.0')->assertDontSee('migration');
})->with([
    'newer image' => ['5.3.0', null],
    'pending migration' => ['5.2.0', 'working'],
]);

it('accepts an untagged build that was migrated by hand', function () {
    useImage('dev-main');
    $this->artisan('migrate', ['--force' => true])->assertExitCode(0);

    $this->get('/up')->assertOk();
});

it('is not ready for another nightly in production', function () {
    useImage('dev-aaaaaaa');
    $this->artisan('seatplus:upgrade', ['--force' => true])->assertExitCode(0);

    useImage('dev-bbbbbbb');
    app()->detectEnvironment(fn (): string => 'production');
    expectNotReady();

    useImage('dev-aaaaaaa');
    app()->detectEnvironment(fn (): string => 'production');
    $this->get('/up')->assertOk();
});

it('keeps the previous image ready after a failed upgrade', function () {
    $this->artisan('seatplus:upgrade', ['--force' => true])->assertExitCode(0);

    useImage('5.3.0', 'broken');
    expect(fn () => $this->artisan('seatplus:upgrade', ['--force' => true])->run())->toThrow(RuntimeException::class, 'This migration is broken.');
    expectNotReady();

    useImage('5.2.0');
    $this->get('/up')->assertOk();
});

it('stays alive but not ready without a database', function () {
    config()->set('database.connections.pgsql.port', 1);
    DB::purge('pgsql');

    expectNotReady()->assertDontSee('SQLSTATE');
    $this->get('/up/live')->assertNoContent();

    config()->set('database.connections.pgsql.port', env('DB_PORT', 5432));
    DB::purge('pgsql');
});

it('stays alive in maintenance mode', function () {
    $this->withoutVite();
    config()->set('app.maintenance.driver', 'cache');
    config()->set('app.maintenance.store', 'array');
    app()->maintenanceMode()->activate([]);

    $this->get('/home')->assertServiceUnavailable();
    $this->get('/up/live')->assertNoContent();
});

it('explains the state in the about command', function () {
    $this->artisan('about', ['--only' => 'seatplus'])
        ->expectsOutputToContain('5.2.0')
        ->expectsOutputToContain('not ready, the database is unreachable or not installed')
        ->assertExitCode(0);
});
