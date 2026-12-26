<?php

use Illuminate\Bus\Batchable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Console\WorkCommand;
use Illuminate\Redis\Events\CommandExecuted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Seatplus\Eveapi\Jobs\Seatplus\Batch\CharacterBatchJob;
use Seatplus\Eveapi\Jobs\Seatplus\UpdateCharacter;
use Seatplus\Eveapi\Models\BatchUpdate;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Services\Jobs\DeadBatchesService;

class BatchedTestJob implements ShouldQueue
{
    use Batchable;
    use Queueable;

    public static int $handled = 0;

    public static bool $fails = false;

    public function handle(): void
    {
        self::$handled++;

        if (self::$fails) {
            $this->fail('failed on purpose');
        }
    }
}

beforeEach(function () {
    clearTestRedis();
    // The test case fakes the queue, but these tests need the jobs in Redis.
    foreach (['queue', 'queue.worker', WorkCommand::class] as $abstract) {
        app()->forgetInstance($abstract);
    }
    app(Kernel::class)->setArtisan(null);
    Queue::clearResolvedInstance('queue');
    config(['queue.default' => 'redis']);
    BatchedTestJob::$handled = 0;
    BatchedTestJob::$fails = false;
});

function dispatchCharacterBatch(string $queue = 'default', array $jobs = [new BatchedTestJob]): string
{
    new CharacterBatchJob(testCharacter()->character_id, $queue, $jobs)->handle();

    return BatchUpdate::sole()->batch_id;
}

function popBatchedJob(): Job
{
    return Queue::connection('redis')->pop('default');
}

function workOnce(): void
{
    Artisan::call('queue:work', ['connection' => 'redis', '--once' => true, '--queue' => 'default', '--sleep' => 0]);
}

function batchExists(string $batchId): bool
{
    return DB::table('job_batches')->where('id', $batchId)->exists();
}

it('releases a character behind a failed chain and keeps the batch', function () {
    BatchedTestJob::$fails = true;
    $deadBatchId = dispatchCharacterBatch(jobs: [[new BatchedTestJob, new BatchedTestJob]]);
    workOnce();
    $this->travel(61)->minutes();

    new UpdateCharacter()->handle();
    expect(Queue::connection('redis')->size('default'))->toBe(0);

    new DeadBatchesService()->releaseCharacters();
    new UpdateCharacter()->handle();

    expect(Queue::connection('redis')->delayedJobs('default')->sole()->name)->toBe(CharacterBatchJob::class)
        ->and(batchExists($deadBatchId))->toBeTrue()
        ->and(dispatchCharacterBatch())->not->toBe($deadBatchId);
});

it('leaves the newer update alone when the old batch is retried', function () {
    BatchedTestJob::$fails = true;
    $oldBatchId = dispatchCharacterBatch(jobs: [[new BatchedTestJob, new BatchedTestJob]]);
    workOnce();
    $this->travel(61)->minutes();
    new DeadBatchesService()->releaseCharacters();
    dispatchCharacterBatch('high');
    $newer = BatchUpdate::sole()->getAttributes();

    BatchedTestJob::$fails = false;
    BatchedTestJob::$handled = 0;
    $this->artisan('queue:retry-batch', ['id' => [$oldBatchId]])->assertSuccessful();
    workOnce();
    workOnce();

    expect(BatchedTestJob::$handled)->toBe(2)
        ->and(DB::table('job_batches')->where('id', $oldBatchId)->value('finished_at'))->not->toBeNull()
        ->and(BatchUpdate::sole()->getAttributes())->toBe($newer);
});

it('releases a character whose batch could not be dispatched', function () {
    BatchUpdate::create(['batchable_id' => testCharacter()->character_id, 'batchable_type' => CharacterInfo::class]);

    $this->travel(59)->minutes();
    new DeadBatchesService()->releaseCharacters();
    expect(BatchUpdate::count())->toBe(1);

    $this->travel(2)->minutes();
    new DeadBatchesService()->releaseCharacters();
    expect(BatchUpdate::count())->toBe(0);
});

it('finds a job that moves from running to delayed during the check', function () {
    $batchId = dispatchCharacterBatch();
    $job = popBatchedJob();
    $this->travel(61)->minutes();
    Redis::connection('default')->setEventDispatcher(app('events'));
    // Only separate reads fire this event, so it fails once the transaction is removed.
    Event::listen(CommandExecuted::class, function (CommandExecuted $event) use ($job) {
        if (strtolower($event->command) === 'zrange' && $event->parameters[0] === 'queues:default:delayed' && ! $job->isReleased()) {
            $job->release(60);
        }
    });

    new DeadBatchesService()->releaseCharacters();

    expect(BatchUpdate::sole()->batch_id)->toBe($batchId);
});

it('releases a character after a Redis data loss', function () {
    dispatchCharacterBatch();
    clearTestRedis();
    $this->travel(61)->minutes();

    new DeadBatchesService()->releaseCharacters();

    expect(BatchUpdate::count())->toBe(0);
});

it('releases a character whose batch ended without recording it', function (Closure $end) {
    $end(DB::table('job_batches')->where('id', dispatchCharacterBatch()));
    clearTestRedis();
    $this->travel(61)->minutes();

    new DeadBatchesService()->releaseCharacters();

    expect(BatchUpdate::count())->toBe(0);
})->with([
    'finished' => [fn ($batch) => $batch->update(['finished_at' => 1])],
    'cancelled' => [fn ($batch) => $batch->update(['cancelled_at' => 1])],
    'pruned' => [fn ($batch) => $batch->delete()],
]);

it('keeps a character whose batch is younger than an hour', function () {
    dispatchCharacterBatch();
    clearTestRedis();
    $this->travel(59)->minutes();

    new DeadBatchesService()->releaseCharacters();

    expect(BatchUpdate::count())->toBe(1);
});

it('never touches an old batch that still has a job in the queue', function (string $queue, Closure $arrange) {
    $batchId = dispatchCharacterBatch($queue, [[new BatchedTestJob, new BatchedTestJob]]);
    $arrange();
    $this->travel(30)->days();

    new DeadBatchesService()->releaseCharacters();
    new DeadBatchesService()->prune();

    expect(batchExists($batchId))->toBeTrue()
        ->and(BatchUpdate::sole()->batch_id)->toBe($batchId);
})->with([
    'waiting' => ['default', fn () => null],
    'waiting on high' => ['high', fn () => null],
    'running' => ['default', fn () => popBatchedJob()],
    'released with a delay' => ['default', fn () => popBatchedJob()->release(60)],
    'next job of the chain' => ['default', fn () => workOnce()],
]);

it('never misses the batch while a chain hands over to its next job', function () {
    $batchId = dispatchCharacterBatch(jobs: [[new BatchedTestJob, new BatchedTestJob]]);
    $this->travel(61)->minutes();
    $checks = 0;
    // Runs the check after every Redis command of the worker, which includes the hand-over.
    $connection = Redis::connection('default');
    $connection->setEventDispatcher(app('events'));
    $checking = false;
    Event::listen(CommandExecuted::class, function () use (&$checks, &$checking) {
        if ($checking || BatchedTestJob::$handled === 2) {
            return;
        }
        $checking = true;
        new DeadBatchesService()->releaseCharacters();
        $checks++;
        $checking = false;
    });

    workOnce();

    expect($checks)->toBeGreaterThan(2)
        ->and(BatchUpdate::sole()->batch_id)->toBe($batchId);
});

it('does not read the queue when no update is blocked', function () {
    dispatchCharacterBatch();
    Redis::shouldReceive('connection')->never();

    new DeadBatchesService()->releaseCharacters();
    new DeadBatchesService()->prune();
});

it('logs the number of released characters', function () {
    dispatchCharacterBatch();
    clearTestRedis();
    $this->travel(61)->minutes();
    Log::spy();

    new DeadBatchesService()->releaseCharacters();
    new DeadBatchesService()->releaseCharacters();

    Log::shouldHaveReceived('info')->once()->with('Released 1 characters behind dead job batches.');
});

it('prunes a dead batch after 48 hours', function (int $hours, bool $exists) {
    $batchId = dispatchCharacterBatch();
    clearTestRedis();
    $this->travel($hours)->hours();

    new DeadBatchesService()->prune();

    expect(batchExists($batchId))->toBe($exists);
})->with([[47, true], [49, false]]);

it('runs a late job of a pruned batch without an error', function () {
    dispatchCharacterBatch();
    $job = popBatchedJob();
    DB::table('job_batches')->delete();

    $job->fire();

    expect(BatchedTestJob::$handled)->toBe(1)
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

it('is scheduled', function (string $name, string $expression) {
    $event = collect(app(Schedule::class)->events())->first(fn ($event) => $event->description === $name);

    expect($event?->expression)->toBe($expression);
})->with([
    ['release-blocked-characters', '0 * * * *'],
    ['prune-dead-batches', '0 0 * * *'],
]);
