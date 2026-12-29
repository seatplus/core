<?php

use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Seatplus\EsiClient\DataTransferObjects\EsiResponse;
use Seatplus\EsiClient\Exceptions\EsiTransportException;
use Seatplus\EsiClient\Exceptions\RequestFailedException;
use Seatplus\Eveapi\Tests\Unit\Jobs\Support\ThrowingEsiJob;

beforeEach(function () {
    clearTestRedis();
    useRedisQueue();
    Exceptions::fake();

    $this->failures = [];
    Event::listen(function (JobFailed $event) {
        $this->failures[] = $event->exception;
    });
});

function failedRequest(int $status): RequestFailedException
{
    return new RequestFailedException(new Exception('failed', $status), new EsiResponse('{"error":"from ESI"}', [], 'now', $status));
}

function workEveryMinute(int $minutes): void
{
    foreach (range(0, $minutes) as $minute) {
        workOnce();
        test()->travel(1)->minutes();
    }
}

it('fails with the real error after three attempts', function (Throwable $throwable) {
    ThrowingEsiJob::$throwable = $throwable;
    ThrowingEsiJob::dispatch();

    workEveryMinute(10);

    expect($this->failures)->toHaveCount(1)
        ->sequence(fn ($failure) => $failure->toBeInstanceOf($throwable::class)
            ->and($failure->value->getMessage())->toBe($throwable->getMessage()));
    Exceptions::assertReportedCount(3);
})->with([
    'a bug' => fn () => new ErrorException('Object of class stdClass could not be converted to float'),
    'a type error' => fn () => new TypeError('must be of type int, null given'),
    'a rejected request' => fn () => failedRequest(403),
]);

it('waits while ESI is down', function (Throwable $throwable) {
    ThrowingEsiJob::$throwable = $throwable;
    ThrowingEsiJob::dispatch();

    workEveryMinute(25);

    expect($this->failures)->toBeEmpty();
    Exceptions::assertReported($throwable::class);
})->with([
    'a server error' => fn () => failedRequest(503),
    'no connection' => fn () => new EsiTransportException('Connection refused'),
]);

it('does not interrupt the caller of a synchronous job', function () {
    ThrowingEsiJob::$throwable = failedRequest(404);

    ThrowingEsiJob::dispatchSync();

    Exceptions::assertReportedCount(1);
});
