<?php

use Illuminate\Bus\Batch;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\BatchRepository;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Laravel\SerializableClosure\SerializableClosure;
use Seatplus\Eveapi\Jobs\Seatplus\Batch\CharacterBatchJob;
use Seatplus\Eveapi\Jobs\Seatplus\UpdateCharacter;
use Seatplus\Eveapi\Models\BatchUpdate;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\RefreshToken;

class CharacterUpdateTestJob implements ShouldQueue
{
    use Batchable;
    use Queueable;

    public function handle(): void {}
}

beforeEach(function () {
    clearTestRedis();
    Queue::fake();
    $this->freezeSecond();
});

function createRefreshTokens(int $count): void
{
    Event::fakeFor(fn () => RefreshToken::factory()->count($count)->scopes([])->create());
}

function recordUpdate(int $characterId, int $startedMinutesAgo, bool $finished = true): void
{
    BatchUpdate::create([
        'batchable_id' => $characterId,
        'batchable_type' => CharacterInfo::class,
        'batch_id' => "batch-{$characterId}",
        'started_at' => now()->subMinutes($startedMinutesAgo),
        'finished_at' => $finished ? now()->subMinutes($startedMinutesAgo)->addSecond() : null,
    ]);
}

/** @return list<int> */
function dispatchedCharacterIds(): array
{
    return Queue::pushed(CharacterBatchJob::class)->pluck('characterId')->all();
}

/** @return list<int> */
function queuedCharacterIds(): array
{
    return Queue::connection('redis')->delayedJobs('default')
        ->filter(fn ($job) => $job->name === CharacterBatchJob::class)
        ->map(fn ($job) => unserialize($job->payload['data']['command'])->characterId)
        ->values()
        ->all();
}

it('updates a sixtieth of the characters per run', function (int $characters, int $expected) {
    createRefreshTokens($characters - RefreshToken::count());

    new UpdateCharacter()->handle();

    expect(dispatchedCharacterIds())->toHaveCount($expected);
})->with([
    'one character' => [1, 1],
    'full hour' => [60, 1],
    'one more than an hour' => [61, 2],
    'backlog of two hours' => [120, 2],
]);

it('counts only characters with a valid token', function () {
    createRefreshTokens(60);
    RefreshToken::query()->where('character_id', '!=', testCharacter()->character_id)->first()->delete();

    new UpdateCharacter()->handle();

    expect(dispatchedCharacterIds())->toHaveCount(1);
});

it('updates new characters first and then the one that has waited longest', function () {
    createRefreshTokens(3);
    [$recent, $oldest, $new, $older] = RefreshToken::query()->orderBy('character_id')->pluck('character_id')->all();
    recordUpdate($recent, 70);
    recordUpdate($oldest, 300);
    recordUpdate($older, 200);

    foreach (range(1, 4) as $run) {
        new UpdateCharacter()->handle();
    }

    expect(dispatchedCharacterIds())->toBe([$new, $oldest, $older, $recent]);
});

it('waits 60 minutes between two starts', function (int $minutes, int $expected) {
    recordUpdate(testCharacter()->character_id, $minutes);

    new UpdateCharacter()->handle();

    expect(dispatchedCharacterIds())->toHaveCount($expected);
})->with([[59, 0], [60, 1]]);

it('passes over a character whose batch is still running', function () {
    createRefreshTokens(1);
    [$running, $waiting] = RefreshToken::query()->orderBy('character_id')->pluck('character_id')->all();
    recordUpdate($running, 600, finished: false);
    recordUpdate($waiting, 90);

    new UpdateCharacter()->handle();

    expect(dispatchedCharacterIds())->toBe([$waiting]);
});

it('does not let a character whose job still waits in the queue block the others', function (?int $startedMinutesAgo) {
    useRedisQueue();
    createRefreshTokens(2);
    $characterIds = RefreshToken::query()->orderBy('character_id')->pluck('character_id')->all();
    if ($startedMinutesAgo) {
        foreach ($characterIds as $characterId) {
            recordUpdate($characterId, $startedMinutesAgo);
        }
    }

    foreach (range(1, 3) as $run) {
        new UpdateCharacter()->handle();
        $this->travel(1)->minutes();
    }

    expect(queuedCharacterIds())->toEqualCanonicalizing($characterIds);
})->with(['new characters' => [null], 'known characters' => [90]]);

it('does not let a character whose job fails before the batch starts block the others', function () {
    useRedisQueue();
    createRefreshTokens(1);
    [$failing, $other] = RefreshToken::query()->orderBy('character_id')->pluck('character_id')->all();
    recordUpdate($failing, 120);
    recordUpdate($other, 90);
    $failed = 0;
    Event::listen(JobFailed::class, function () use (&$failed) {
        $failed++;
    });
    $this->mock(BatchRepository::class)->shouldReceive('store')->andThrow(new RuntimeException('no batch'));

    new UpdateCharacter()->handle();
    expect(queuedCharacterIds())->toBe([$failing]);
    $this->travel(1)->minutes();
    Artisan::call('queue:work', ['connection' => 'redis', '--once' => true, '--tries' => 1, '--sleep' => 0]);
    expect($failed)->toBe(1);

    new UpdateCharacter()->handle();

    expect(queuedCharacterIds())->toBe([$other]);

    $this->travel(60)->minutes();
    new UpdateCharacter()->handle();

    expect(queuedCharacterIds())->toEqualCanonicalizing([$other, $failing]);
});

it('runs the planned update even if the hourly limit is used up', function () {
    useRedisQueue();
    $characterId = testCharacter()->character_id;

    foreach (range(1, 2) as $run) {
        BatchUpdate::query()->delete();
        new UpdateCharacter()->handle();
        workOnce();

        expect(BatchUpdate::sole())->batch_id->not->toBeNull()->batchable_id->toBe($characterId);
        Artisan::call('queue:clear', ['connection' => 'redis', '--queue' => 'default', '--force' => true]);
    }
});

it('keeps the hourly limit for other updates in the default queue', function () {
    useRedisQueue();

    foreach ([1, 0] as $batches) {
        DB::table('job_batches')->delete();
        BatchUpdate::query()->delete();
        CharacterBatchJob::dispatch(testCharacter()->character_id);
        workOnce();

        expect(DB::table('job_batches')->count())->toBe($batches);
        Artisan::call('queue:clear', ['connection' => 'redis', '--queue' => 'default', '--force' => true]);
    }
});

it('starts a backlog of planned runs one per minute', function () {
    useRedisQueue();
    createRefreshTokens(3);
    $event = collect(resolve(Schedule::class)->events())->first(fn ($event) => $event->description === UpdateCharacter::class);
    foreach (range(1, 3) as $hour) {
        $event->run(app());
        $this->travel(61)->minutes();
    }

    foreach (range(1, 3) as $run) {
        workOnce();
    }
    expect(BatchUpdate::count())->toBe(1);

    Artisan::call('queue:clear', ['connection' => 'redis', '--queue' => 'default', '--force' => true]);
    $this->travel(1)->minutes();
    $event->run(app());
    workOnce();
    expect(BatchUpdate::count())->toBe(2);
});

it('does not limit requested updates of single characters', function () {
    useRedisQueue();
    createRefreshTokens(1);
    RefreshToken::all()->each(fn (RefreshToken $token) => UpdateCharacter::dispatch($token));

    workOnce();
    workOnce();

    expect(Queue::connection('redis')->size('high'))->toBe(2);
});

it('runs a job of 5.2.0-rc.4 without planning the next one', function () {
    Exceptions::fake();
    useRedisQueue();
    CharacterBatchJob::dispatch(testCharacter()->character_id, 'default', [new CharacterUpdateTestJob], reschedule: true);
    // rc.4 did not know this property, and a default value is not serialized.
    expect(Redis::connection()->lindex('queues:default', 0))->toContain('reschedule')->not->toContain('scheduled\\');

    workOnce();
    expect(BatchUpdate::sole()->batch_id)->not->toBeNull();
    workOnce();

    Exceptions::assertNothingReported();
    expect(BatchUpdate::sole()->finished_at)->not->toBeNull()
        ->and(Queue::connection('redis')->size('default'))->toBe(0);
});

it('ends the chain of a batch that 5.2.0-rc.4 has started', function () {
    Exceptions::fake();
    useRedisQueue();
    $characterId = testCharacter()->character_id;
    CharacterBatchJob::dispatch($characterId, 'default', [new CharacterUpdateTestJob]);
    workOnce();

    // A batch stores the source of its callbacks, so the code of rc.4 still runs after the upgrade.
    $callback = Closure::bind(function (Batch $batch) use ($characterId) {
        BatchUpdate::where('batch_id', $batch->id)->update(['finished_at' => now()]);
        CharacterBatchJob::dispatch($characterId, 'default', reschedule: true)
            // @phpstan-ignore outOfClass.self (the closure is bound to the job)
            ->delay(now()->addMinutes(self::REFRESH_DELAY_MINUTES));
    }, null, CharacterBatchJob::class);
    $options = ['queue' => 'default', 'allowFailures' => true, 'finally' => [new SerializableClosure($callback)]];
    DB::table('job_batches')->update(['options' => base64_encode(serialize($options))]);

    workOnce();
    $this->travel(5)->minutes();
    workOnce();

    Exceptions::assertNothingReported();
    expect(BatchUpdate::sole()->finished_at)->not->toBeNull()
        ->and(DB::table('job_batches')->count())->toBe(1)
        ->and(Queue::connection('redis')->size('default'))->toBe(0);
});
