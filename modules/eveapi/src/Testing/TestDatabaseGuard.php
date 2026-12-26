<?php

namespace Seatplus\Eveapi\Testing;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\ConfigurationUrlParser;
use RuntimeException;

final class TestDatabaseGuard
{
    public static function check(Repository $config): string
    {
        $connection = $config->get("database.connections.{$config->get('database.default')}");
        // A connection url overrides the configured database name.
        $database = is_array($connection) ? (new ConfigurationUrlParser)->parseConfiguration($connection)['database'] ?? '' : '';

        if (! is_string($database) || ! str_ends_with($database, '_test')) {
            throw new RuntimeException('The test database is '.json_encode($database).', but its name must end in "_test".');
        }

        return $database;
    }
}
