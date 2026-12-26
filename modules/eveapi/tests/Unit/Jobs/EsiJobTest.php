<?php

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use Seatplus\EsiClient\DataTransferObjects\EsiResponse;
use Seatplus\EsiClient\EsiClient;
use Seatplus\EsiClient\Exceptions\EsiErrorLimitedException;
use Seatplus\EsiClient\Exceptions\EsiRateLimitedException;
use Seatplus\EsiClient\Exceptions\RequestFailedException;
use Seatplus\EsiSchema\Resources\Mail\GetCharactersCharacterIdMail;
use Seatplus\Eveapi\Exceptions\InvalidRefreshTokenException;
use Seatplus\Eveapi\Exceptions\UndecryptableRefreshTokenException;
use Seatplus\Eveapi\Models\RefreshToken;
use Seatplus\Eveapi\Services\Esi\AccessTokenProvider;
use Seatplus\Eveapi\Services\Esi\InvalidTokenThrottleService;
use Seatplus\Eveapi\Services\Esi\RecordingEsiClient;
use Seatplus\Eveapi\Tests\Support\FakeCcp;
use Seatplus\Eveapi\Tests\Unit\Jobs\Support\TestableEsiJob;
use Seatplus\Eveapi\Tests\Unit\Jobs\Support\TestableEsiJobWithOperation;
use Seatplus\Eveapi\Tests\Unit\Jobs\Support\TestableEsiJobWithoutRateLimit;

it('calls executeJob via handle', function () {
    $esi = Mockery::mock(EsiClient::class);
    $tokenService = Mockery::mock(AccessTokenProvider::class);
    $throttle = Mockery::mock(InvalidTokenThrottleService::class);

    $job = new TestableEsiJob;
    $job->handle($esi, $tokenService, $throttle);

    expect($job->executed)->toBeTrue();
});

it('does not apply auth for public endpoints', function () {
    $esi = Mockery::mock(EsiClient::class);
    $esi->shouldNotReceive('withToken');

    $tokenService = Mockery::mock(AccessTokenProvider::class);
    $tokenService->shouldNotReceive('get');

    $throttle = Mockery::mock(InvalidTokenThrottleService::class);

    $job = new TestableEsiJob;
    $job->handle($esi, $tokenService, $throttle);
});

it('injects auth token when getRefreshToken returns a token', function () {
    $refreshToken = testCharacter()->refreshToken;

    $authenticatedEsi = Mockery::mock(EsiClient::class);

    $esi = Mockery::mock(EsiClient::class);
    $esi->shouldReceive('withToken')
        ->with('access-token')
        ->once()
        ->andReturn($authenticatedEsi);

    $tokenService = Mockery::mock(AccessTokenProvider::class);
    $tokenService->shouldReceive('get')->with($refreshToken)->once()->andReturn('access-token');

    $throttle = Mockery::mock(InvalidTokenThrottleService::class);

    $job = new TestableEsiJob;
    $job->refreshToken = $refreshToken;
    $job->handle($esi, $tokenService, $throttle);

    expect($job->receivedEsi)->toBe($authenticatedEsi);
});

it('catches EsiRateLimitedException and releases the job', function () {
    $esi = Mockery::mock(EsiClient::class);
    $tokenService = Mockery::mock(AccessTokenProvider::class);
    $throttle = Mockery::mock(InvalidTokenThrottleService::class);

    $job = new TestableEsiJob;
    $job->executeCallback = fn () => throw new EsiRateLimitedException(120);

    $job->handle($esi, $tokenService, $throttle);

    expect($job->released)->toBeTrue()
        ->and($job->releasedAfter)->toBe(120);
});

it('catches EsiErrorLimitedException and releases the job', function () {
    $esi = Mockery::mock(EsiClient::class);
    $tokenService = Mockery::mock(AccessTokenProvider::class);
    $throttle = Mockery::mock(InvalidTokenThrottleService::class);

    $job = new TestableEsiJob;
    $job->executeCallback = fn () => throw new EsiErrorLimitedException(60);

    $job->handle($esi, $tokenService, $throttle);

    expect($job->released)->toBeTrue()
        ->and($job->releasedAfter)->toBe(60);
});

it('rethrows unexpected exceptions from executeJob', function () {
    $esi = Mockery::mock(EsiClient::class);
    $tokenService = Mockery::mock(AccessTokenProvider::class);
    $throttle = Mockery::mock(InvalidTokenThrottleService::class);

    $job = new TestableEsiJob;
    $job->executeCallback = fn () => throw new RequestFailedException(
        new Exception('failed', 500),
        new EsiResponse(json_encode([]), [], 'now', 500)
    );

    $job->handle($esi, $tokenService, $throttle);
})->throws(RequestFailedException::class);

it('permanently fails the job when token service throws InvalidRefreshTokenException', function () {
    $esi = Mockery::mock(EsiClient::class);

    $tokenService = Mockery::mock(AccessTokenProvider::class);
    $tokenService->shouldReceive('get')
        ->once()
        ->andThrow(new InvalidRefreshTokenException('Token is invalid', 400));

    $refreshToken = testCharacter()->refreshToken;

    $throttle = Mockery::mock(InvalidTokenThrottleService::class);
    $throttle->shouldReceive('hit')->with($refreshToken->character_id)->once()->andReturn(false);

    $job = new TestableEsiJob;
    $job->refreshToken = $refreshToken;
    $job->handle($esi, $tokenService, $throttle);

    expect($job->failed)->toBeTrue()
        ->and($job->failedWith)->toBeInstanceOf(InvalidRefreshTokenException::class);
});

it('calls setContext on RecordingEsiClient before executeJob', function () {
    $esi = Mockery::mock(RecordingEsiClient::class, function (MockInterface $mock) {
        $mock->shouldReceive('setContext')->with('global', null, null, null)->once();
    });

    $tokenService = Mockery::mock(AccessTokenProvider::class);
    $throttle = Mockery::mock(InvalidTokenThrottleService::class);

    $job = new TestableEsiJob;
    $job->handle($esi, $tokenService, $throttle);

    expect($job->receivedEsi)->toBe($esi);
});

it('does not soft-delete the token when failure count is below threshold', function () {
    $esi = Mockery::mock(EsiClient::class);

    $refreshToken = testCharacter()->refreshToken;

    $tokenService = Mockery::mock(AccessTokenProvider::class);
    $tokenService->shouldReceive('get')
        ->once()
        ->andThrow(new InvalidRefreshTokenException('Token is invalid', 400));

    $throttle = Mockery::mock(InvalidTokenThrottleService::class);
    $throttle->shouldReceive('hit')->with($refreshToken->character_id)->once()->andReturn(false);

    $job = new TestableEsiJob;
    $job->refreshToken = $refreshToken;
    $job->handle($esi, $tokenService, $throttle);

    expect($refreshToken->fresh())->not->toBeNull()
        ->and($refreshToken->fresh()->deleted_at)->toBeNull();
});

it('releases the job when another process holds the refresh lock', function () {
    $tokenService = Mockery::mock(AccessTokenProvider::class);
    $tokenService->shouldReceive('get')->once()->andThrow(new LockTimeoutException);
    $throttle = Mockery::mock(InvalidTokenThrottleService::class);

    $job = new TestableEsiJob;
    $job->refreshToken = testCharacter()->refreshToken;
    $job->handle(Mockery::mock(EsiClient::class), $tokenService, $throttle);

    expect($job->releasedAfter)->toBe(10)
        ->and($job->failed)->toBeFalse()
        ->and($job->executed)->toBeFalse();
});

it('fails without counting or deleting when the refresh token cannot be decrypted', function () {
    $tokenService = Mockery::mock(AccessTokenProvider::class);
    $tokenService->shouldReceive('get')->once()->andThrow(new UndecryptableRefreshTokenException);
    $throttle = Mockery::mock(InvalidTokenThrottleService::class);
    $throttle->shouldNotReceive('hit');

    $job = new TestableEsiJob;
    $job->refreshToken = testCharacter()->refreshToken;
    $job->handle(Mockery::mock(EsiClient::class), $tokenService, $throttle);

    expect($job->failedWith)->toBeInstanceOf(UndecryptableRefreshTokenException::class)
        ->and($job->refreshToken->fresh()->trashed())->toBeFalse();
});

it('reports a refresh problem to the caller of a sync job', function (Exception $exception) {
    $tokenService = Mockery::mock(AccessTokenProvider::class);
    $tokenService->shouldReceive('get')->once()->andThrow($exception);

    $job = new TestableEsiJob;
    $job->refreshToken = testCharacter()->refreshToken;
    $job->setJob(new SyncJob(app(), '{}', 'sync', 'sync'));

    expect(fn () => $job->handle(Mockery::mock(EsiClient::class), $tokenService, Mockery::mock(InvalidTokenThrottleService::class)))
        ->toThrow($exception::class)
        ->and($job->released)->toBeFalse();
})->with([
    'lock timeout' => [new LockTimeoutException],
    'other APP_KEY' => [new UndecryptableRefreshTokenException],
]);

it('deletes a revoked token after repeated refreshes through the real services', function () {
    clearTestRedis();
    FakeCcp::fake(fn () => FakeCcp::rejected(400, 'invalid_grant'));
    $refreshToken = testCharacter()->refreshToken;

    foreach (range(1, InvalidTokenThrottleService::MAX_FAILURES) as $attempt) {
        expect($refreshToken->fresh()->trashed())->toBeFalse();

        $job = new TestableEsiJob;
        $job->refreshToken = $refreshToken;
        app()->call([$job, 'handle']);

        expect($job->failedWith)->toBeInstanceOf(InvalidRefreshTokenException::class);
    }

    expect(RefreshToken::find($refreshToken->character_id))->toBeNull();
});

it('never deletes a token because CCP is down or the client is misconfigured', function (int $status, string $error) {
    clearTestRedis();
    FakeCcp::fake(fn () => FakeCcp::rejected($status, $error));
    $refreshToken = testCharacter()->refreshToken;

    foreach (range(1, InvalidTokenThrottleService::MAX_FAILURES + 1) as $attempt) {
        $job = new TestableEsiJob;
        $job->refreshToken = $refreshToken;
        expect(fn () => app()->call([$job, 'handle']))->toThrow(RequestFailedException::class);
    }

    expect(RefreshToken::find($refreshToken->character_id))->not->toBeNull();
})->with([[503, 'server_error'], [401, 'invalid_client']]);

it('fetches the access token before it opens the transaction', function () {
    $levels = [];
    $tokenService = Mockery::mock(AccessTokenProvider::class);
    $tokenService->shouldReceive('get')->once()->andReturnUsing(function () use (&$levels) {
        $levels[] = DB::transactionLevel();

        return 'access-token';
    });
    $esi = Mockery::mock(EsiClient::class);
    $esi->shouldReceive('withToken')->andReturnSelf();
    $before = DB::transactionLevel();

    $job = new TestableEsiJob;
    $job->refreshToken = testCharacter()->refreshToken;
    $job->executeCallback = function () use (&$levels) {
        $levels[] = DB::transactionLevel();
    };
    $job->handle($esi, $tokenService, Mockery::mock(InvalidTokenThrottleService::class));

    expect($levels)->toBe([$before, $before + 1]);
});

it('soft-deletes the token when failure count reaches the threshold', function () {
    $esi = Mockery::mock(EsiClient::class);

    $refreshToken = testCharacter()->refreshToken;

    $tokenService = Mockery::mock(app(AccessTokenProvider::class))->makePartial();
    $tokenService->shouldReceive('get')
        ->once()
        ->andThrow(new InvalidRefreshTokenException('Token is invalid', 400, rejectedCiphertext: $refreshToken->getRawOriginal('refresh_token')));

    $throttle = Mockery::mock(InvalidTokenThrottleService::class);
    $throttle->shouldReceive('hit')->with($refreshToken->character_id)->once()->andReturn(true);

    $job = new TestableEsiJob;
    $job->refreshToken = $refreshToken;
    $job->handle($esi, $tokenService, $throttle);

    expect($job->failed)->toBeTrue();

    $refreshToken->refresh();
    expect($refreshToken->deleted_at)->not->toBeNull();
});

it('rateLimitGroup returns global when OPERATION_CLASS is empty', function () {
    $job = new TestableEsiJob;

    expect($job->rateLimitGroup())->toBe('global');
});

it('rateLimitGroup returns RATE_LIMIT_GROUP constant from OPERATION_CLASS', function () {
    $job = new TestableEsiJobWithOperation;

    expect($job->rateLimitGroup())->toBe(GetCharactersCharacterIdMail::RATE_LIMIT_GROUP);
});

it('rateLimitCharacterId returns null for public endpoints', function () {
    $job = new TestableEsiJob;

    expect($job->rateLimitCharacterId())->toBeNull();
});

it('rateLimitCharacterId returns character_id from refresh token', function () {
    $job = new TestableEsiJob;
    $job->refreshToken = testCharacter()->refreshToken;

    expect($job->rateLimitCharacterId())->toBe(testCharacter()->character_id);
});

it('uniqueId returns tags joined with comma and space', function () {
    $job = new TestableEsiJob;

    expect($job->uniqueId())->toBe('test, esijob');
});

it('backoff returns array of delay values in seconds', function () {
    $job = new TestableEsiJob;

    expect($job->backoff())->toBe([60, 300, 600]);
});

it('bounds retries by time and genuine errors, not a fixed attempt count', function () {
    $job = new TestableEsiJob;

    // No fixed attempt cap: rate-limit releases (flow control) must never accumulate into
    // MaxAttemptsExceeded. Failure is bounded by genuine errors + a time deadline instead.
    expect($job->tries)->toBe(0)
        ->and($job->maxExceptions)->toBe(3);
});

it('retryUntil returns a deadline 30 minutes out', function () {
    Carbon::setTestNow('2026-07-11 12:00:00');

    $job = new TestableEsiJob;

    expect($job->retryUntil())->toEqual(now()->addMinutes(30));

    Carbon::setTestNow();
});

it('degrades to null quota and the global group for endpoints without rate-limit metadata', function () {
    $job = new TestableEsiJobWithoutRateLimit;

    expect($job->rateLimitMaxTokens())->toBeNull()
        ->and($job->rateLimitWindowSeconds())->toBeNull()
        ->and($job->rateLimitGroup())->toBe('global');
});
