<?php

use App\Upgrade\ReleaseVersion;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

function upgradeDatabase(): string
{
    // The process id lets test files run in parallel, and the hash keeps the name below the 63 characters Postgres allows.
    return 'seatplus_upgrade_'.hash('crc32b', test()->suiteDatabase).'_'.getmypid().'_test';
}

function createUpgradeDatabase(): void
{
    $database = upgradeDatabase();
    DB::statement("drop database if exists \"{$database}\" with (force)");
    DB::statement("create database \"{$database}\"");
}

function dropUpgradeDatabase(): void
{
    useDatabase(test()->suiteDatabase);
    DB::statement('drop database if exists "'.upgradeDatabase().'" with (force)');
}

function useDatabase(string $database): void
{
    config()->set('database.connections.pgsql.database', $database);
    DB::purge('pgsql');
}

/** Stands in for the image with this version, optionally shipping the migrations of a fixture. */
function useImage(string $version, ?string $migrations = null): void
{
    $database = config('database.connections.pgsql.database');
    test()->refreshApplication();
    useDatabase($database);
    config()->set('app.debug', false);
    app()->instance(ReleaseVersion::class, ReleaseVersion::parse($version));
    Queue::fake();

    if ($migrations) {
        app('migrator')->path(__DIR__."/fixtures/{$migrations}");
    }
}

function recordInstallation(?string $version, ?string $preUpgradedTo = null): void
{
    if (! Schema::hasTable('seatplus_installation')) {
        Artisan::call('migrate', ['--force' => true, '--path' => 'database/migrations/0001_01_01_000000_create_seatplus_installation_table.php']);
    }

    DB::table('seatplus_installation')->updateOrInsert(['id' => 1], ['current_version' => $version, 'pre_upgraded_to' => $preUpgradedTo]);
}

function databaseState(): array
{
    return [
        'tables' => Schema::getTableListing(),
        'installation' => Schema::hasTable('seatplus_installation') ? DB::table('seatplus_installation')->get()->toArray() : null,
    ];
}
