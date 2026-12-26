<?php

use Illuminate\Config\Repository;
use Seatplus\Eveapi\Testing\TestDatabaseGuard;

function databaseConfig(array $connection): Repository
{
    return new Repository(['database' => ['default' => 'pgsql', 'connections' => ['pgsql' => $connection]]]);
}

it('accepts a database whose name ends in _test', function (array $connection) {
    TestDatabaseGuard::check(databaseConfig($connection));
})->with([
    'name' => [['database' => 'seatplus_web_test']],
    'url' => [['database' => 'seatplus', 'url' => 'pgsql://user:secret@127.0.0.1/seatplus_test']],
])->throwsNoExceptions();

it('aborts for any other database', function (array $connection) {
    TestDatabaseGuard::check(databaseConfig($connection));
})->with([
    'dev database' => [['database' => 'seatplus']],
    'suffix in the middle' => [['database' => 'seatplus_test_copy']],
    'empty' => [['database' => '']],
    'null' => [['database' => null]],
    'missing' => [[]],
    'url overrides the name' => [['database' => 'seatplus_test', 'url' => 'pgsql://user:secret@127.0.0.1/seatplus']],
])->throws(RuntimeException::class);

it('aborts without a configured connection', function (array $config) {
    TestDatabaseGuard::check(new Repository($config));
})->with([
    'no database config' => [[]],
    'unknown default' => [['database' => ['default' => 'mysql', 'connections' => []]]],
])->throws(RuntimeException::class);

it('does not leak the credentials of a database url', function () {
    TestDatabaseGuard::check(databaseConfig(['url' => 'pgsql://user:hunter2@127.0.0.1/seatplus']));
})->throws(RuntimeException::class, 'The test database is "seatplus", but its name must end in "_test".');
