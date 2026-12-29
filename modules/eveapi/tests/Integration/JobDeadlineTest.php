<?php

use GuzzleHttp\Psr7\Response;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Seatplus\EsiClient\EsiClient;
use Seatplus\Eveapi\Jobs\EsiJob;
use Seatplus\Eveapi\Jobs\Universe\ResolveUniverseStructureByIdJob;
use Seatplus\Eveapi\Tests\Support\FakeEsi;

beforeEach(function () {
    clearTestRedis();
    // The module does not own the table failed_jobs.
    $this->failedJobs = tempnam(sys_get_temp_dir(), 'failed-jobs');
    config(['queue.failed' => ['driver' => 'file', 'path' => $this->failedJobs]]);
    useRedisQueue();
    Exceptions::fake();
    FakeEsi::start();
    FakeEsi::answerWith(fn () => FakeEsi::json(['name' => 'From ESI']));

    WaitingJob::$runs = 0;
    WaitingJob::$waits = true;

    $this->failures = [];
    Event::listen(function (JobFailed $event) {
        $this->failures[] = $event->exception->getMessage();
    });
});

afterEach(function () {
    FakeEsi::stop();
    File::delete($this->failedJobs);
});

class WaitingJob extends EsiJob
{
    public static int $runs = 0;

    public static bool $waits = true;

    public function executeJob(EsiClient $esi): void
    {
        self::$runs++;
        $esi->invoke(method: 'get', path: '/corporations/{corporation_id}/', pathValues: ['corporation_id' => 98000001]);

        if (self::$waits) {
            $this->release(60);
        }
    }

    public function tags(): array
    {
        return ['waiting'];
    }
}

/** Queues the job the way 5.2.0-rc.4 did. */
function queueWithOldDeadline(int $retryUntil): void
{
    WaitingJob::dispatch();
    $payload = json_decode(Redis::lpop('queues:default'), true);
    Queue::connection('redis')->pushRaw(json_encode([...$payload, 'retryUntil' => $retryUntil]), 'default');
}

it('runs a job that waited longer than the deadline for a worker', function () {
    WaitingJob::dispatch();

    $this->travel(31)->minutes();
    workOnce();

    expect(WaitingJob::$runs)->toBe(1)
        ->and($this->failures)->toBeEmpty();
});

it('fails 30 minutes after the first start, however often the job was released', function () {
    WaitingJob::dispatch();
    $this->travel(20)->minutes();

    foreach ([0, 15, 15] as $minutes) {
        $this->travel($minutes)->minutes();
        workOnce();
    }
    expect(WaitingJob::$runs)->toBe(3)
        ->and($this->failures)->toBeEmpty();

    WaitingJob::$waits = false;
    $this->travel(1)->minutes();
    workOnce();

    expect(WaitingJob::$runs)->toBe(3)
        ->and($this->failures)->toBe(['The job was not done 30 minutes after its first start.'])
        ->and(FakeEsi::cachedFiles())->toBe('');

    WaitingJob::dispatch();
    expect(Queue::connection('redis')->size('default'))->toBe(1);
});

it('gives a job a new deadline when it is retried by hand', function () {
    WaitingJob::dispatch();
    workOnce();
    $this->travel(31)->minutes();
    workOnce();
    expect($this->failures)->toHaveCount(1);

    Artisan::call('queue:retry', ['id' => ['all']]);
    workOnce();

    expect(WaitingJob::$runs)->toBe(2)
        ->and($this->failures)->toHaveCount(1);
});

it('keeps running when the cache was cleared', function () {
    WaitingJob::dispatch();
    workOnce();
    Cache::flush();

    $this->travel(31)->minutes();
    workOnce();
    expect(WaitingJob::$runs)->toBe(2);

    $this->travel(31)->minutes();
    workOnce();
    expect(WaitingJob::$runs)->toBe(2)
        ->and($this->failures)->toHaveCount(1);
});

it('ends a job whose worker is killed every time', function () {
    WaitingJob::dispatch();

    // A killed worker leaves the job reserved, so it comes back after retry_after.
    foreach (range(1, 2) as $attempt) {
        event(new JobProcessing('redis', Queue::connection('redis')->pop('default')));
        $this->travel(16)->minutes();
    }
    workOnce();

    expect(WaitingJob::$runs)->toBe(0)
        ->and($this->failures)->toHaveCount(1);
});

it('ends a structure job although its throttle catches every error', function () {
    FakeEsi::answerWith(fn () => new Response(403, [], '{"error":"Forbidden"}'));
    ResolveUniverseStructureByIdJob::dispatch(testCharacter()->character_id, 1_000_000_000_001);

    workOnce();
    expect(FakeEsi::$requests)->toBe(1)
        ->and($this->failures)->toBeEmpty();

    $this->travel(31)->minutes();
    workOnce();

    expect(FakeEsi::$requests)->toBe(1)
        ->and($this->failures)->toBe(['The job was not done 30 minutes after its first start.']);
});

it('runs a job that an older version queued', function () {
    queueWithOldDeadline(now()->addMinutes(30)->getTimestamp());

    workOnce();

    expect(WaitingJob::$runs)->toBe(1)
        ->and($this->failures)->toBeEmpty();
});

it('can retry a job that failed in an older version', function () {
    queueWithOldDeadline(now()->subMinute()->getTimestamp());
    workOnce();
    expect(WaitingJob::$runs)->toBe(0)
        ->and($this->failures)->toHaveCount(1);

    Artisan::call('queue:retry', ['id' => ['all']]);
    workOnce();

    expect(WaitingJob::$runs)->toBe(1)
        ->and($this->failures)->toHaveCount(1);
});
