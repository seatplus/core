<?php

namespace Seatplus\Eveapi\Testing;

use Illuminate\Contracts\Config\Repository;
use Laravel\Horizon\Horizon;

final class TestRedisPrefix
{
    public static function apply(Repository $config, string $database): void
    {
        $config->set('database.redis.options.prefix', "{$database}:");
        $config->set('horizon.prefix', "{$database}_horizon:");
        // Horizon copied its connection while registering, so it needs the new prefix again.
        Horizon::use('default');
    }
}
