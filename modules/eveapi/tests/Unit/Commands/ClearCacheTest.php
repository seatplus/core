<?php

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Seatplus\Eveapi\EveapiServiceProvider;
use Seatplus\Eveapi\Jobs\Seatplus\Batch\CharacterBatchJob;
use Seatplus\Eveapi\Jobs\Seatplus\UpdateCharacter;
use Seatplus\Eveapi\Models\BatchUpdate;
use Seatplus\Eveapi\Models\Character\CharacterInfo;

class UniqueTestJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public static int $handled = 0;

    public function handle(): void
    {
        self::$handled++;
    }
}

beforeEach(function () {
    clearTestRedis();
    UniqueTestJob::$handled = 0;
});

// The test case fakes the queue, but these tests need the jobs and their locks in Redis.
function useRedisQueue(): void
{
    config(['queue.default' => 'redis', 'cache.default' => 'redis']);
    foreach (['queue', 'cache.store'] as $abstract) {
        app()->forgetInstance($abstract);
    }
    Queue::clearResolvedInstance('queue');
}

function createPendingBatchUpdate(?string $batchId): BatchUpdate
{
    return BatchUpdate::create([
        'batchable_id' => testCharacter()->character_id,
        'batchable_type' => CharacterInfo::class,
        'batch_id' => $batchId,
        'started_at' => now(),
    ]);
}

function createJobBatch(string $id): void
{
    DB::table('job_batches')->insert([
        'id' => $id,
        'name' => 'test',
        'total_jobs' => 2,
        'pending_jobs' => 1,
        'failed_jobs' => 0,
        'failed_job_ids' => '[]',
        'created_at' => now()->timestamp,
    ]);
}

it('clears all caches when force option is provided', function () {
    $this->artisan('seatplus:cache:clear', ['--force' => true])
        ->expectsOutput('SeAT plus Cache Clearing Tool')
        ->expectsOutput('Clearing the Redis Cache')
        ->expectsOutput('Clearing the Artisan Cache')
        ->expectsOutput('cleanup pending batch updates')
        ->expectsOutput('success')
        ->assertExitCode(0);
});

it('prompts for confirmation when force option is not provided', function () {
    $this->artisan('seatplus:cache:clear')
        ->expectsOutput('SeAT plus Cache Clearing Tool')
        ->expectsQuestion('This is a full reset: it removes all caches, waiting jobs, locks and Horizon data. Continue?', 'no')
        ->expectsOutput('Exiting without clearing cache')
        ->assertExitCode(0);
});

it('clears caches when confirmation is given', function () {
    $this->artisan('seatplus:cache:clear')
        ->expectsOutput('SeAT plus Cache Clearing Tool')
        ->expectsQuestion('This is a full reset: it removes all caches, waiting jobs, locks and Horizon data. Continue?', 'yes')
        ->expectsOutput('Clearing the Redis Cache')
        ->expectsOutput('Clearing the Artisan Cache')
        ->expectsOutput('cleanup pending batch updates')
        ->expectsOutput('success')
        ->assertExitCode(0);
});

it('handles exception when Redis cache clearing fails', function () {
    Redis::shouldReceive('connection')->andThrow(new Exception('Redis error'));

    $this->artisan('seatplus:cache:clear', ['--force' => true])
        ->expectsOutput('SeAT plus Cache Clearing Tool')
        ->expectsOutput('Clearing the Redis Cache')
        ->expectsOutput('Failed to clear the Redis Cache. Error: Redis error')
        ->expectsOutput('Clearing the Artisan Cache')
        ->expectsOutput('cleanup pending batch updates')
        ->expectsOutput('success')
        ->assertExitCode(0);
});

it('resets everything of this installation in Redis', function () {
    config(['cache.default' => 'redis']);
    Redis::connection('default')->rpush('queues:high', 'waiting-job');
    Redis::connection('default')->zadd('queues:high:delayed', 1, 'delayed-job');
    Redis::connection('default')->zadd('queues:high:reserved', 1, 'reserved-job');
    Redis::connection('default')->set('esi_ratelimit:characters:1', 'state');
    Redis::connection('horizon')->hset('some-job-id', 'status', 'pending');
    Cache::put('entry', 'value', 60);
    Cache::lock('some-lock', 60)->get();

    $this->artisan('seatplus:cache:clear', ['--force' => true])->assertSuccessful();

    foreach (['default', 'cache', 'horizon'] as $connection) {
        $prefix = Redis::connection($connection)->_prefix('');
        expect(Redis::connection($connection)->keys('*'))->toBe([], "{$prefix} still has keys");
    }
});

it('removes waiting, delayed and running jobs from every queue', function () {
    useRedisQueue();
    $queue = Queue::connection('redis');
    foreach (EveapiServiceProvider::QUEUES as $name) {
        $queue->push(new UniqueTestJob, queue: $name);
        $queue->pop($name);
        $queue->push(new UniqueTestJob, queue: $name);
        $queue->later(60, new UniqueTestJob, queue: $name);
        expect($queue->size($name))->toBe(3);
    }

    $this->artisan('seatplus:cache:clear', ['--force' => true])->assertSuccessful();

    foreach (EveapiServiceProvider::QUEUES as $name) {
        expect($queue->size($name))->toBe(0);
    }
});

it('keeps the keys of other installations', function (string $connection) {
    $client = Redis::connection($connection)->client();
    $prefix = $client->getOption(\Redis::OPT_PREFIX);
    $foreignKey = 'foreign-'.$prefix.'queues:high';
    $client->setOption(\Redis::OPT_PREFIX, '');
    $client->set($foreignKey, 'foreign', 60);
    $client->setOption(\Redis::OPT_PREFIX, $prefix);

    $this->artisan('seatplus:cache:clear', ['--force' => true])->assertSuccessful();

    $client->setOption(\Redis::OPT_PREFIX, '');
    $value = $client->get($foreignKey);
    $client->del($foreignKey);
    $client->setOption(\Redis::OPT_PREFIX, $prefix);

    expect($value)->toBe('foreign');
})->with(['default', 'cache', 'horizon']);

it('refuses to run without a Redis prefix of its own', function (array $connection) {
    createJobBatch('in-flight');
    // Only this unused database would be emptied if the check ever broke.
    config(['database.redis' => ['client' => 'phpredis', 'unprefixed' => ['host' => env('REDIS_HOST', '127.0.0.1'), 'port' => env('REDIS_PORT', 6379), 'database' => 15, ...$connection]]]);
    app()->forgetInstance('redis');
    Redis::clearResolvedInstance('redis');

    expect(fn () => Artisan::call('seatplus:cache:clear', ['--force' => true]))
        ->toThrow(RuntimeException::class, 'has no prefix of its own')
        ->and(DB::table('job_batches')->count())->toBe(1);
})->with([
    'no prefix' => [[]],
    'empty prefix on the connection' => [['prefix' => '', 'options' => ['prefix' => 'ignored:']]],
    'empty HORIZON_PREFIX' => [['options' => ['prefix' => 'horizon:']]],
]);

it('keeps everything except the cache entries on a plain cache:clear', function () {
    config(['cache.default' => 'redis']);
    Redis::connection('default')->rpush('queues:high', 'queued-job');
    Redis::connection('horizon')->hset('some-job-id', 'status', 'pending');
    Redis::connection('default')->set('esi_ratelimit:characters:1', 'state');
    Cache::put('entry', 'value', 60);
    Cache::lock('unique-job', 60)->get();

    $this->artisan('cache:clear')->assertSuccessful();

    expect(Cache::get('entry'))->toBeNull()
        ->and(Redis::connection('default')->lrange('queues:high', 0, -1))->toBe(['queued-job'])
        ->and(Redis::connection('horizon')->hget('some-job-id', 'status'))->toBe('pending')
        ->and(Redis::connection('default')->get('esi_ratelimit:characters:1'))->toBe('state')
        ->and(Cache::lock('unique-job', 60)->get())->toBeFalse();
});

it('lets a unique job that was already queued run again', function () {
    useRedisQueue();
    UniqueTestJob::dispatch();
    UniqueTestJob::dispatch();
    expect(Queue::connection('redis')->size('default'))->toBe(1);

    $this->artisan('seatplus:cache:clear', ['--force' => true])->assertSuccessful();
    expect(Queue::connection('redis')->size('default'))->toBe(0);

    UniqueTestJob::dispatch();
    Queue::connection('redis')->pop('default')->fire();
    expect(UniqueTestJob::$handled)->toBe(1);
});

it('updates a character behind a stuck batch on the next run', function (?string $batchId, bool $started) {
    useRedisQueue();
    createJobBatch('in-flight');
    $batchUpdate = createPendingBatchUpdate($batchId);
    if (! $started) {
        $batchUpdate->update(['started_at' => null]);
    }

    new UpdateCharacter()->handle();
    expect(Queue::connection('redis')->size('default'))->toBe(0);

    $this->artisan('seatplus:cache:clear', ['--force' => true])->assertSuccessful();
    new UpdateCharacter()->handle();

    expect(Queue::connection('redis')->delayedJobs('default')->sole()->name)->toBe(CharacterBatchJob::class)
        ->and(DB::table('job_batches')->count())->toBe(0);
})->with([
    'batch in flight' => ['in-flight', true],
    'missing batch' => ['missing', true],
    'never dispatched' => [null, false],
]);

it('keeps the record of a finished update', function () {
    $batchUpdate = createPendingBatchUpdate('done');
    $batchUpdate->update(['finished_at' => now()]);

    $this->artisan('seatplus:cache:clear', ['--force' => true])->assertSuccessful();

    expect($batchUpdate->fresh())->not->toBeNull();
});

it('lets a running job finish after the reset', function () {
    useRedisQueue();
    UniqueTestJob::dispatch();
    $job = Queue::connection('redis')->pop('default');

    $this->artisan('seatplus:cache:clear', ['--force' => true])->assertSuccessful();
    $job->fire();

    expect(UniqueTestJob::$handled)->toBe(1)
        ->and($job->isDeleted())->toBeTrue()
        ->and(Queue::connection('redis')->size('default'))->toBe(0);
});
