<?php

use Illuminate\Support\Facades\Redis;

it('keeps the Redis and Horizon keys of a suite in the namespace of its database', function () {
    $database = config('database.connections.pgsql.database');

    expect(Redis::connection('default')->_prefix(''))->toBe("{$database}:")
        ->and(Redis::connection('cache')->_prefix(''))->toBe("{$database}:")
        ->and(Redis::connection('horizon')->_prefix(''))->toBe("{$database}_horizon:");
});
