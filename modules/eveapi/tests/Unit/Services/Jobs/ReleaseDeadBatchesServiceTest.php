<?php

use Illuminate\Bus\Batchable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Seatplus\Eveapi\Jobs\Seatplus\Batch\CharacterBatchJob;
use Seatplus\Eveapi\Jobs\Seatplus\UpdateCharacter;
use Seatplus\Eveapi\Models\BatchUpdate;
use Seatplus\Eveapi\Services\Jobs\ReleaseDeadBatchesService;

class BatchedTestJob implements ShouldQueue
{
    use Batchable;
    use Queueable;

    public static bool $handled = false;

    public function handle(): void
    {
        self::$handled = true;
    }
}

beforeEach(function () {
    clearTestRedis();
    // The test case fakes the queue, but these tests need the jobs in Redis.
    app()->forgetInstance('queue');
    Queue::clearResolvedInstance('queue');
    config(['queue.default' => 'redis']);
    BatchedTestJob::$handled = false;
});

function dispatchCharacterBatch(string $queue = 'default'): string
{
    new CharacterBatchJob(testCharacter()->character_id, $queue, [new BatchedTestJob])->handle();

    return BatchUpdate::sole()->batch_id;
}

function releaseDeadBatches(): void
{
    $service = new ReleaseDeadBatchesService;
    $service();
}

function popBatchedJob(): Job
{
    return Queue::connection('redis')->pop('default');
}

it('releases a dead batch, so that the character is updated again', function () {
    $deadBatchId = dispatchCharacterBatch();
    clearTestRedis();
    $this->travel(49)->hours();

    new UpdateCharacter()->handle();
    expect(Queue::connection('redis')->size('default'))->toBe(0);

    releaseDeadBatches();
    new UpdateCharacter()->handle();
    expect(Queue::connection('redis')->delayedJobs('default')->sole()->name)->toBe(CharacterBatchJob::class);

    $newBatchId = dispatchCharacterBatch();
    expect($newBatchId)->not->toBe($deadBatchId)
        ->and(DB::table('job_batches')->pluck('id')->all())->toBe([$newBatchId]);
});

it('keeps a young unfinished batch', function () {
    $batchId = dispatchCharacterBatch();
    clearTestRedis();
    $this->travel(47)->hours();

    releaseDeadBatches();

    expect(DB::table('job_batches')->where('id', $batchId)->exists())->toBeTrue()
        ->and(BatchUpdate::sole()->batch_id)->toBe($batchId);
});

it('keeps an old batch that still has a job in the queue', function (string $queue, Closure $arrange) {
    $batchId = dispatchCharacterBatch($queue);
    $arrange();
    $this->travel(30)->days();

    releaseDeadBatches();

    expect(DB::table('job_batches')->where('id', $batchId)->exists())->toBeTrue()
        ->and(BatchUpdate::sole()->batch_id)->toBe($batchId);
})->with([
    'waiting' => ['default', fn () => null],
    'waiting on high' => ['high', fn () => null],
    'running' => ['default', fn () => popBatchedJob()],
    'released with a delay' => ['default', fn () => popBatchedJob()->release(60)],
]);

it('releases a character whose batch ended without recording it', function (array $batch) {
    $batchId = dispatchCharacterBatch();
    DB::table('job_batches')->where('id', $batchId)->update($batch);
    clearTestRedis();
    $this->travel(49)->hours();

    releaseDeadBatches();

    expect(BatchUpdate::count())->toBe(0);
})->with([
    'finished' => [['finished_at' => 1]],
    'cancelled' => [['cancelled_at' => 1]],
]);

it('logs only blocked characters as released', function (?string $finishedAt, int $released) {
    dispatchCharacterBatch();
    BatchUpdate::query()->update(['finished_at' => $finishedAt]);
    clearTestRedis();
    $this->travel(49)->hours();
    Log::spy();

    releaseDeadBatches();

    Log::shouldHaveReceived('info')->once()->with("Dead job batches: {$released} characters released, 1 batches pruned.");
})->with([
    'blocked character' => [null, 1],
    'batch that ended with a failed job' => ['2026-01-01', 0],
]);

it('runs a late job of a pruned batch without an error', function () {
    dispatchCharacterBatch();
    $job = popBatchedJob();
    DB::table('job_batches')->delete();

    $job->fire();

    expect(BatchedTestJob::$handled)->toBeTrue()
        ->and($job->hasFailed())->toBeFalse()
        ->and(Queue::connection('redis')->size('default'))->toBe(0);
});

it('skips a late maintenance job of a pruned batch', function (string $class) {
    new $class()->withBatchId('pruned')->handle();

    expect(Queue::connection('redis')->size('default'))->toBe(0);
})->with(function () {
    foreach (glob(__DIR__.'/../../../../src/Jobs/Hydrate/Maintenance/GetMissing*.php') as $file) {
        yield basename($file, '.php') => 'Seatplus\\Eveapi\\Jobs\\Hydrate\\Maintenance\\'.basename($file, '.php');
    }
});

it('is scheduled daily', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => $event->description === ReleaseDeadBatchesService::class);

    expect($event?->expression)->toBe('0 0 * * *');
});
