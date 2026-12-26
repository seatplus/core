<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Seatplus\Eveapi\Models\BatchUpdate;
use Seatplus\Eveapi\Models\Character\CharacterInfo;

beforeEach(fn () => clearTestRedis());

function createPendingBatchUpdate(?string $batchId): BatchUpdate
{
    return BatchUpdate::create([
        'batchable_id' => testCharacter()->character_id,
        'batchable_type' => CharacterInfo::class,
        'batch_id' => $batchId,
        'started_at' => now(),
    ]);
}

function createJobBatch(string $id, ?int $finishedAt = null, ?int $cancelledAt = null): void
{
    DB::table('job_batches')->insert([
        'id' => $id,
        'name' => 'test',
        'total_jobs' => 2,
        'pending_jobs' => 1,
        'failed_jobs' => 0,
        'failed_job_ids' => '[]',
        'created_at' => now()->timestamp,
        'finished_at' => $finishedAt,
        'cancelled_at' => $cancelledAt,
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
        ->expectsQuestion('Are you sure you want to clear ALL caches (file/redis)?', 'no')
        ->expectsOutput('Exiting without clearing cache')
        ->assertExitCode(0);
});

it('clears caches when confirmation is given', function () {
    $this->artisan('seatplus:cache:clear')
        ->expectsOutput('SeAT plus Cache Clearing Tool')
        ->expectsQuestion('Are you sure you want to clear ALL caches (file/redis)?', 'yes')
        ->expectsOutput('Clearing the Redis Cache')
        ->expectsOutput('Clearing the Artisan Cache')
        ->expectsOutput('cleanup pending batch updates')
        ->expectsOutput('success')
        ->assertExitCode(0);
});

it('handles exception when Redis cache clearing fails', function () {
    Redis::shouldReceive('connection')->with('cache')->andThrow(new Exception('Redis error'));

    $this->artisan('seatplus:cache:clear', ['--force' => true])
        ->expectsOutput('SeAT plus Cache Clearing Tool')
        ->expectsOutput('Clearing the Redis Cache')
        ->expectsOutput('Failed to clear the Redis Cache. Error: Redis error')
        ->expectsOutput('Clearing the Artisan Cache')
        ->expectsOutput('cleanup pending batch updates')
        ->expectsOutput('success')
        ->assertExitCode(0);
});

it('clears the cache but keeps queued jobs, Horizon data, locks and rate limits', function () {
    config(['cache.default' => 'redis']);
    Redis::connection('default')->rpush('queues:high', 'queued-job');
    Redis::connection('horizon')->hset('some-job-id', 'status', 'pending');
    Redis::connection('default')->set('esi_ratelimit:characters:1', 'state');
    Cache::put('entry', 'value', 60);
    Cache::lock('unique-job', 60)->get();

    $this->artisan('seatplus:cache:clear', ['--force' => true])->assertSuccessful();

    expect(Cache::get('entry'))->toBeNull()
        ->and(Redis::connection('default')->lrange('queues:high', 0, -1))->toBe(['queued-job'])
        ->and(Redis::connection('horizon')->hget('some-job-id', 'status'))->toBe('pending')
        ->and(Redis::connection('default')->get('esi_ratelimit:characters:1'))->toBe('state')
        ->and(Cache::lock('unique-job', 60)->get())->toBeFalse();
});

it('keeps a batch that is in flight', function () {
    createJobBatch('in-flight');
    $batchUpdate = createPendingBatchUpdate('in-flight');

    $this->artisan('seatplus:cache:clear', ['--force' => true])->assertSuccessful();

    expect(DB::table('job_batches')->where('id', 'in-flight')->exists())->toBeTrue()
        ->and($batchUpdate->fresh())->not->toBeNull();
});

it('removes a pending batch update whose batch no longer runs', function (?string $batchId, Closure $arrange) {
    $arrange();
    $batchUpdate = createPendingBatchUpdate($batchId);

    $this->artisan('seatplus:cache:clear', ['--force' => true])->assertSuccessful();

    expect($batchUpdate->fresh())->toBeNull();
})->with([
    'no batch' => [null, fn () => null],
    'missing batch' => ['missing', fn () => null],
    'finished batch' => ['finished', fn () => createJobBatch('finished', finishedAt: 1)],
    'cancelled batch' => ['cancelled', fn () => createJobBatch('cancelled', cancelledAt: 1)],
]);
