<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Seatplus\Eveapi\Services\Cache\PrefixedRedisStore;

beforeEach(function () {
    clearTestRedis();
    config(['cache.default' => 'redis']);
    $this->foreignKey = config('database.connections.pgsql.database').'-foreign:entry';
});

afterEach(function () {
    withoutRedisPrefix(fn (\Redis $client) => $client->del($this->foreignKey));
});

function withoutRedisPrefix(Closure $callback): mixed
{
    $client = Redis::connection('cache')->client();
    $prefix = $client->getOption(\Redis::OPT_PREFIX);
    $client->setOption(\Redis::OPT_PREFIX, '');

    try {
        return $callback($client);
    } finally {
        $client->setOption(\Redis::OPT_PREFIX, $prefix);
    }
}

it('is the store behind the redis cache driver', function () {
    expect(Cache::store('redis')->getStore())->toBeInstanceOf(PrefixedRedisStore::class);
});

it('keeps keys of another prefix in the same database', function (Closure $flush) {
    withoutRedisPrefix(fn (\Redis $client) => $client->set($this->foreignKey, 'foreign'));
    Cache::put('entry', 'value', 60);

    $flush();

    expect(Cache::get('entry'))->toBeNull()
        ->and(withoutRedisPrefix(fn (\Redis $client) => $client->get($this->foreignKey)))->toBe('foreign');
})->with([
    'cache flush' => [fn () => Cache::flush()],
    'cache:clear' => [fn () => Artisan::call('cache:clear')],
    'seatplus:cache:clear' => [fn () => Artisan::call('seatplus:cache:clear', ['--force' => true])],
]);

it('clears more entries than one scan returns', function () {
    Cache::putMany(collect(range(1, 2500))->mapWithKeys(fn (int $id) => ["entry:{$id}" => $id])->all(), 60);

    Cache::flush();

    // @phpstan-ignore method.notFound (the redis cache driver uses the PrefixedRedisStore)
    expect(Cache::getStore()->connection()->keys('*'))->toBe([]);
});

it('treats glob characters in the prefix literally', function () {
    $store = new PrefixedRedisStore(resolve('redis'), 'a[b]*?', 'cache');
    $other = new PrefixedRedisStore(resolve('redis'), 'ab-other', 'cache');
    $store->put('entry', 'value', 60);
    $other->put('entry', 'value', 60);

    $store->flush();

    expect($store->get('entry'))->toBeNull()
        ->and($other->get('entry'))->toBe('value');

    $other->flush();
});

it('clears locks but keeps queued jobs on the same connection', function () {
    Redis::connection('default')->rpush('queues:high', 'queued-job');
    Cache::lock('some-lock', 60)->get();

    $this->artisan('cache:clear', ['--locks' => true])->assertSuccessful();

    expect(Cache::lock('some-lock', 60)->get())->toBeTrue()
        ->and(Redis::connection('default')->lrange('queues:high', 0, -1))->toBe(['queued-job']);
});

it('refuses to clear locks that share the connection of the cache', function () {
    new PrefixedRedisStore(resolve('redis'), 'prefix', 'cache')->setLockConnection('cache')->flushLocks();
})->throws(RuntimeException::class);
