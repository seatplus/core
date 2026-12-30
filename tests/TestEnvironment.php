<?php

namespace Tests;

use Dotenv\Dotenv;
use Illuminate\Support\Str;
use PDO;

final class TestEnvironment
{
    private const array DEFAULTS = [
        'DB_HOST' => '127.0.0.1',
        'DB_PORT' => '5432',
        'DB_DATABASE' => 'seatplus',
        'DB_USERNAME' => 'seatplus',
        'DB_PASSWORD' => 'secret',
        'REDIS_HOST' => '127.0.0.1',
        'REDIS_PORT' => '6379',
        'REDIS_PASSWORD' => 'null',
    ];

    /** Testbench does not read .env, and every worktree and parallel process needs a database of its own. */
    public static function load(): void
    {
        $file = dirname(__DIR__).'/.env';
        $fromFile = is_file($file) ? Dotenv::parse((string) file_get_contents($file)) : [];
        $values = [];

        foreach (self::DEFAULTS as $name => $default) {
            $values[$name] = getenv($name) ?: ($fromFile[$name] ?? null) ?: $default;
        }

        $base = Str::chopEnd($values['DB_DATABASE'], '_test');
        $token = getenv('TEST_TOKEN');
        $values['DB_DATABASE'] = $token === false ? "{$base}_test" : "{$base}_{$token}_test";

        if ($token !== false) {
            self::createDatabaseIfMissing($values);
        }

        // PHPUnit keeps variables that exist, so these win over every phpunit.xml.
        foreach ($values as $name => $value) {
            putenv("{$name}={$value}");
            $_ENV[$name] = $_SERVER[$name] = $value;
        }
    }

    /** @param  array<string, string>  $values */
    private static function createDatabaseIfMissing(array $values): void
    {
        $connection = new PDO(
            "pgsql:host={$values['DB_HOST']};port={$values['DB_PORT']};dbname=postgres",
            $values['DB_USERNAME'],
            $values['DB_PASSWORD'],
        );

        $query = $connection->prepare('select 1 from pg_database where datname = ?');
        $query->execute([$values['DB_DATABASE']]);

        if ($query->fetchColumn() === false) {
            $connection->exec("create database \"{$values['DB_DATABASE']}\"");
        }
    }
}
