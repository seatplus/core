<?php

use App\Console\Commands\UpgradeCommand;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    $this->suiteDatabase = config('database.connections.pgsql.database');
    createUpgradeDatabase();
    useDatabase(upgradeDatabase());
});

afterEach(function () {
    dropUpgradeDatabase();
});

function startUpgrade(string $version, string $migrations = 'working'): InvokedProcess
{
    return Process::path(base_path())
        ->env(['DB_DATABASE' => upgradeDatabase(), 'APP_ENV' => 'testing', 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32))])
        ->start([PHP_BINARY, 'tests/Feature/Upgrade/fixtures/upgrade.php', $version, $migrations]);
}

function waitForLockHolder(): void
{
    // pg_locks lists the locks of every database on the server.
    $isHeld = fn (): bool => DB::table('pg_locks')->whereRaw('database = (select oid from pg_database where datname = current_database())')->where(['locktype' => 'advisory', 'objid' => UpgradeCommand::LOCK_KEY, 'granted' => true])->exists();

    retry(100, fn () => throw_unless($isHeld(), RuntimeException::class, 'No upgrade holds the lock.'), 50);
}

it('lets one of two containers started together do the work', function (?string $installed) {
    if ($installed) {
        useImage($installed);
        $this->artisan('seatplus:upgrade', ['--force' => true])->assertExitCode(0);
    }

    $results = collect([startUpgrade('5.3.0'), startUpgrade('5.3.0')])->map->wait();
    $output = $results->map->output()->implode('');

    expect($results->map->exitCode()->all())->toBe([0, 0], $output)
        ->and(substr_count($output, 'is now on 5.3.0'))->toBe(1)
        ->and(substr_count($output, 'already on 5.3.0'))->toBe(1)
        ->and(DB::table('upgrade_probe')->count())->toBe(1)
        ->and(DB::table('seatplus_installation')->sole())
        ->current_version->toBe('5.3.0')
        ->previous_version->toBe($installed);
})->with([
    'fresh database' => [null],
    'existing installation' => ['5.2.0'],
]);

it('takes over when the container it waits for fails', function (string $migrations, bool $succeeds) {
    $first = startUpgrade('5.3.0', 'broken');
    waitForLockHolder();
    $second = startUpgrade('5.3.0', $migrations);

    expect($first->wait()->exitCode())->not->toBe(0);

    $result = $second->wait();
    expect($result->successful())->toBe($succeeds, $result->output().$result->errorOutput())
        ->and($result->output().$result->errorOutput())->toContain($succeeds ? 'Waiting for another upgrade' : 'This migration is broken')
        ->and(DB::table('seatplus_installation')->value('current_version'))->toBe($succeeds ? '5.3.0' : null);
})->with([
    'and finishes the upgrade' => ['working', true],
    'and fails as well' => ['broken', false],
]);
