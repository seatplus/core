<?php

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Cache\Events\WritingKey;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;
use Psr\Http\Message\RequestInterface;
use Seatplus\EsiClient\DataTransferObjects\EsiAuthentication;
use Seatplus\EsiClient\Exceptions\EsiTransportException;
use Seatplus\EsiClient\Exceptions\RequestFailedException;
use Seatplus\EsiClient\Fetcher\GuzzleFetcher;
use Seatplus\Eveapi\Events\EsiScopesChanged;
use Seatplus\Eveapi\Events\RefreshTokenCreated;
use Seatplus\Eveapi\Exceptions\InvalidRefreshTokenException;
use Seatplus\Eveapi\Exceptions\UndecryptableRefreshTokenException;
use Seatplus\Eveapi\Models\RefreshToken;
use Seatplus\Eveapi\Services\Esi\AccessTokenCache;
use Seatplus\Eveapi\Services\Esi\AccessTokenProvider;
use Seatplus\Eveapi\Services\Esi\InvalidTokenThrottleService;
use Seatplus\Eveapi\Services\Esi\RefreshTokenGrantService;
use Seatplus\Eveapi\Tests\Support\FakeCcp;

beforeEach(function () {
    config(['cache.default' => 'redis']);
    clearTestRedis();

    $this->refresh_token = Event::fakeFor(fn () => RefreshToken::factory()->create(['refresh_token' => 'original-refresh']));
    $this->character_id = $this->refresh_token->character_id;
});

afterEach(fn () => clearTestRedis());

function accessToken(int $characterId): string
{
    return resolve(AccessTokenProvider::class)->get($characterId);
}

function storeGrant(int $characterId, string $name, array $scopes = ['public'], bool $onlyIfWidening = false): void
{
    resolve(RefreshTokenGrantService::class)->store(
        characterId: $characterId,
        refreshToken: "{$name}-refresh",
        accessToken: "{$name}-access",
        expiresIn: 1200,
        scopes: $scopes,
        onlyIfWidening: $onlyIfWidening,
    );
}

function storedRefreshToken(int $characterId): string
{
    return RefreshToken::findOrFail($characterId)->refresh_token;
}

function failAccessTokenWrites(): void
{
    Event::listen(WritingKey::class, function (WritingKey $event) {
        if (str_starts_with($event->key, 'esi_access_token:')) {
            throw new RedisException('went away');
        }
    });
}

function useOtherAppKey(): void
{
    $encrypter = new Encrypter(random_bytes(32), 'aes-256-cbc');
    Crypt::swap($encrypter);
    app()->instance('encrypter', $encrypter);
}

it('refreshes once and then serves the access token from the cache', function () {
    $requests = [];
    $token = FakeCcp::accessToken();
    FakeCcp::fake(function (RequestInterface $request) use (&$requests, $token) {
        $requests[] = (string) $request->getBody();

        return FakeCcp::granted('rotated-refresh', $token);
    });

    expect(resolve(AccessTokenProvider::class)->get($this->refresh_token))->toBe($token)
        ->and(accessToken($this->character_id))->toBe($token)
        ->and($requests)->toBe(['grant_type=refresh_token&refresh_token=original-refresh'])
        ->and(storedRefreshToken($this->character_id))->toBe('rotated-refresh');
});

it('stores only ciphertext and no access token in the database', function () {
    $token = FakeCcp::accessToken();
    FakeCcp::fake(fn () => FakeCcp::granted('rotated-refresh', $token));
    accessToken($this->character_id);

    $row = (array) DB::table('refresh_tokens')->where('character_id', $this->character_id)->sole();

    expect(json_encode($row))->not->toContain('rotated-refresh')->not->toContain($token)
        ->and(Crypt::decryptString($row['refresh_token']))->toBe('rotated-refresh')
        ->and(Schema::hasColumns('refresh_tokens', ['token']))->toBeFalse()
        ->and(Schema::hasColumns('refresh_tokens', ['expires_on']))->toBeFalse()
        ->and(Schema::getColumnType('refresh_tokens', 'refresh_token'))->toBe('text')
        ->and(Schema::getColumnType('refresh_tokens', 'scopes'))->toBe('jsonb');
});

it('stores only ciphertext in Redis and expires it two minutes before the token', function () {
    $token = FakeCcp::accessToken();
    FakeCcp::fake(fn () => FakeCcp::granted('rotated-refresh', $token, expiresIn: 1200));
    accessToken($this->character_id);

    $redis = Redis::connection('cache');
    $key = config('cache.prefix').AccessTokenCache::key($this->character_id);

    expect($redis->get($key))->toBeString()->not->toContain($token)
        ->and(Cache::get(AccessTokenCache::key($this->character_id)))->not->toBe($token)
        ->and($redis->ttl($key))->toBeGreaterThan(1070)->toBeLessThanOrEqual(1080);
});

it('serves a token that esi-client still accepts at the very end of its cache entry', function () {
    FakeCcp::fake(fn () => FakeCcp::granted('rotated-refresh', FakeCcp::accessToken(), expiresIn: 1200));
    $token = accessToken($this->character_id);

    $this->travel(Redis::connection('cache')->ttl(config('cache.prefix').AccessTokenCache::key($this->character_id)))->seconds();

    $cached = accessToken($this->character_id);
    $esi = new MockHandler([new Response(200, [], '{}')]);
    $fetcher = new GuzzleFetcher(
        authentication: new EsiAuthentication($cached, '', tokenExpires: EsiAuthentication::expiresFromToken($cached)),
        client: new Client(['handler' => HandlerStack::create($esi)]),
    );
    $fetcher->call('GET', 'https://esi.evetech.net/characters/1/assets');

    expect($cached)->toBe($token)
        ->and($esi->getLastRequest()->getHeaderLine('Authorization'))->toBe("Bearer {$token}");
});

it('keeps the refresh token when CCP does not send a new one', function () {
    $token = FakeCcp::accessToken();
    FakeCcp::fake(fn () => new Response(200, [], json_encode(['access_token' => $token, 'expires_in' => 1200])));

    expect(accessToken($this->character_id))->toBe($token)
        ->and(storedRefreshToken($this->character_id))->toBe('original-refresh');
});

it('does not cache a token that expires within two minutes', function () {
    FakeCcp::fake(fn () => FakeCcp::granted('rotated-refresh', FakeCcp::accessToken(), expiresIn: 120));
    accessToken($this->character_id);

    expect(Cache::has(AccessTokenCache::key($this->character_id)))->toBeFalse();
});

it('keeps the rotated refresh token and serves the caller when the cache write fails', function () {
    Exceptions::fake();
    $token = FakeCcp::accessToken();
    FakeCcp::fake(function () use ($token) {
        failAccessTokenWrites();

        return FakeCcp::granted('rotated-refresh', $token);
    });

    expect(accessToken($this->character_id))->toBe($token)
        ->and(storedRefreshToken($this->character_id))->toBe('rotated-refresh');
    Exceptions::assertReported(RedisException::class);
});

it('keeps the rotated refresh token when the access token cannot be verified', function (Closure $jwks) {
    FakeCcp::fake(fn () => FakeCcp::granted('rotated-refresh', FakeCcp::accessToken()), $jwks);

    expect(fn () => accessToken($this->character_id))->toThrow(EsiTransportException::class)
        ->and(storedRefreshToken($this->character_id))->toBe('rotated-refresh')
        ->and(Cache::has(AccessTokenCache::key($this->character_id)))->toBeFalse();
})->with([
    'server error' => [fn () => new Response(503)],
    'unreachable' => [fn () => throw new ConnectException('timed out', new Request('GET', 'jwks'))],
]);

it('does not hand out an access token with a foreign signature', function () {
    FakeCcp::fake(fn () => FakeCcp::granted('rotated-refresh', FakeCcp::accessToken().'x'));

    expect(fn () => accessToken($this->character_id))->toThrow(UnexpectedValueException::class)
        ->and(Cache::has(AccessTokenCache::key($this->character_id)))->toBeFalse();
});

it('keeps the token on every failure that is not an invalid grant', function (Closure $response, string $exception) {
    FakeCcp::fake($response);

    foreach (range(1, InvalidTokenThrottleService::MAX_FAILURES + 1) as $ignored) {
        expect(fn () => accessToken($this->character_id))->toThrow($exception);
    }

    expect(storedRefreshToken($this->character_id))->toBe('original-refresh');
})->with([
    'server error' => [fn () => FakeCcp::rejected(502, 'server_error'), RequestFailedException::class],
    'rate limit' => [fn () => FakeCcp::rejected(429, 'slow_down'), RequestFailedException::class],
    'wrong client secret' => [fn () => FakeCcp::rejected(401, 'invalid_client'), RequestFailedException::class],
    'bad request' => [fn () => FakeCcp::rejected(400, 'invalid_request'), RequestFailedException::class],
    'no body' => [fn () => new Response(400), RequestFailedException::class],
    'timeout' => [fn () => throw new ConnectException('timed out', new Request('POST', 'token')), EsiTransportException::class],
]);

it('logs the OAuth error of a rejected client, but no token', function () {
    Log::spy();
    FakeCcp::fake(fn () => FakeCcp::rejected(401, 'invalid_client'));

    expect(fn () => accessToken($this->character_id))->toThrow(RequestFailedException::class);

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context) => $context === [
        'character_id' => $this->character_id,
        'status' => 401,
        'error' => 'invalid_client',
    ] && ! str_contains($message, 'original-refresh'));
});

it('recognises an invalid grant in a real response and rejects exactly that token', function (int $status) {
    FakeCcp::fake(fn () => FakeCcp::rejected($status, 'invalid_grant'));

    try {
        accessToken($this->character_id);
        $this->fail('The grant was accepted.');
    } catch (InvalidRefreshTokenException $exception) {
        expect($exception->rejectedCiphertext)->toBe($this->refresh_token->getRawOriginal('refresh_token'))
            ->and((string) $exception)->not->toContain('original-refresh');
    }

    resolve(AccessTokenProvider::class)->deleteRejected($this->character_id, $exception);

    expect(RefreshToken::find($this->character_id))->toBeNull()
        ->and(RefreshToken::withTrashed()->find($this->character_id))->not->toBeNull();
})->with([400, 401]);

it('does not delete a newer grant because the older one was rejected', function () {
    FakeCcp::fake(fn () => FakeCcp::rejected(400, 'invalid_grant'));

    try {
        accessToken($this->character_id);
    } catch (InvalidRefreshTokenException $exception) {
        storeGrant($this->character_id, 'login');
        resolve(AccessTokenProvider::class)->deleteRejected($this->character_id, $exception);
    }

    expect(storedRefreshToken($this->character_id))->toBe('login-refresh')
        ->and(accessToken($this->character_id))->toBe('login-access');
});

it('starts over when another process rotated the token that CCP rejected', function () {
    $token = FakeCcp::accessToken();
    $sent = [];
    FakeCcp::fake(function (RequestInterface $request) use (&$sent, $token) {
        $sent[] = (string) $request->getBody();

        if (count($sent) > 1) {
            return FakeCcp::granted('second-rotation', $token);
        }

        RefreshToken::findOrFail($this->character_id)->update(['refresh_token' => 'first-rotation']);

        return FakeCcp::rejected(400, 'invalid_grant');
    });

    expect(accessToken($this->character_id))->toBe($token)
        ->and($sent)->toHaveCount(2)
        ->and($sent[1])->toContain('first-rotation')
        ->and(storedRefreshToken($this->character_id))->toBe('second-rotation');
});

it('gives up when the grant changes during both attempts', function () {
    $logins = 0;
    FakeCcp::fake(function () use (&$logins) {
        $logins++;
        RefreshToken::findOrFail($this->character_id)->update(['refresh_token' => "login-{$logins}"]);

        return FakeCcp::granted('stale-refresh', FakeCcp::accessToken());
    });

    expect(fn () => accessToken($this->character_id))->toThrow(RuntimeException::class)
        ->and(storedRefreshToken($this->character_id))->toBe('login-2')
        ->and(Cache::has(AccessTokenCache::key($this->character_id)))->toBeFalse();
});

it('lets a login win over a running refresh whose lock expired', function () {
    FakeCcp::fake(function () {
        Cache::lock(AccessTokenCache::lockKey($this->character_id))->forceRelease();
        storeGrant($this->character_id, 'login');

        return FakeCcp::granted('stale-refresh', FakeCcp::accessToken());
    });

    expect(accessToken($this->character_id))->toBe('login-access')
        ->and(storedRefreshToken($this->character_id))->toBe('login-refresh')
        ->and(accessToken($this->character_id))->toBe('login-access');
});

it('drops an access token that reaches the cache after the grant was replaced', function () {
    $ciphertext = $this->refresh_token->getRawOriginal('refresh_token');
    storeGrant($this->character_id, 'login');

    resolve(AccessTokenCache::class)->put($this->character_id, 'stale-access', 1200, $ciphertext);

    expect(resolve(AccessTokenCache::class)->get($this->character_id))->toBeNull();
});

it('leaves no access token behind when the token is deleted during a refresh', function () {
    FakeCcp::fake(function () {
        RefreshToken::findOrFail($this->character_id)->delete();

        return FakeCcp::granted('rotated-refresh', FakeCcp::accessToken());
    });

    expect(fn () => accessToken($this->character_id))->toThrow(InvalidRefreshTokenException::class)
        ->and(Cache::has(AccessTokenCache::key($this->character_id)))->toBeFalse()
        ->and(RefreshToken::find($this->character_id))->toBeNull();
});

it('forgets the access token when the token is deleted', function (string $method) {
    storeGrant($this->character_id, 'login');
    expect(Cache::has(AccessTokenCache::key($this->character_id)))->toBeTrue();

    RefreshToken::findOrFail($this->character_id)->{$method}();

    expect(Cache::has(AccessTokenCache::key($this->character_id)))->toBeFalse();
})->with(['delete', 'forceDelete']);

it('does not ask CCP for a missing or trashed token', function () {
    FakeCcp::fake(fn () => throw new LogicException('CCP was called.'));
    $this->refresh_token->delete();

    expect(fn () => accessToken($this->character_id))->toThrow(InvalidRefreshTokenException::class)
        ->and(fn () => accessToken(1))->toThrow(InvalidRefreshTokenException::class);
});

it('refreshes when the cached value cannot be decrypted', function () {
    $token = FakeCcp::accessToken();
    Cache::put(AccessTokenCache::key($this->character_id), 'garbage', 600);
    FakeCcp::fake(fn () => FakeCcp::granted('rotated-refresh', $token));

    expect(accessToken($this->character_id))->toBe($token);
});

it('keeps a refresh token that another APP_KEY encrypted, until the user logs in again', function () {
    FakeCcp::fake(fn () => throw new LogicException('CCP was called.'));
    useOtherAppKey();

    expect(fn () => accessToken($this->character_id))->toThrow(UndecryptableRefreshTokenException::class)
        ->and(RefreshToken::find($this->character_id))->not->toBeNull();

    storeGrant($this->character_id, 'login', $this->refresh_token->scopes, onlyIfWidening: true);

    expect(storedRefreshToken($this->character_id))->toBe('login-refresh')
        ->and(accessToken($this->character_id))->toBe('login-access');
});

it('gives up on the lock instead of refreshing in parallel', function () {
    Sleep::fake(syncWithCarbon: true);
    FakeCcp::fake(fn () => throw new LogicException('CCP was called.'));
    Cache::lock(AccessTokenCache::lockKey($this->character_id), 60)->get();

    expect(fn () => accessToken($this->character_id))->toThrow(LockTimeoutException::class);
});

it('stores a login even when the lock stays taken', function () {
    Sleep::fake(syncWithCarbon: true);
    Cache::lock(AccessTokenCache::lockKey($this->character_id), 60)->get();

    storeGrant($this->character_id, 'login');

    expect(storedRefreshToken($this->character_id))->toBe('login-refresh');
});

it('finishes both SSO requests well before the lock expires', function () {
    $client = app()->contextual[AccessTokenProvider::class][Client::class]();

    expect($client->getConfig('connect_timeout'))->toBeGreaterThan(0)
        ->and($client->getConfig('timeout'))->toBeGreaterThan(0)
        ->and($client->getConfig('timeout') * 2)->toBeLessThan(AccessTokenCache::LOCK_SECONDS);
});

it('creates the token of a new character without announcing scopes', function () {
    Event::fake([EsiScopesChanged::class, RefreshTokenCreated::class]);

    storeGrant(4711, 'login', ['a'], onlyIfWidening: true);

    Event::assertDispatched(RefreshTokenCreated::class);
    Event::assertNotDispatched(EsiScopesChanged::class);
    expect(storedRefreshToken(4711))->toBe('login-refresh')
        ->and(RefreshToken::findOrFail(4711)->scopes)->toBe(['a'])
        ->and(accessToken(4711))->toBe('login-access');
});

it('keeps a healthy token when a guest login does not widen its scopes', function () {
    storeGrant($this->character_id, 'login', $this->refresh_token->scopes, onlyIfWidening: true);

    expect(storedRefreshToken($this->character_id))->toBe('original-refresh')
        ->and(Cache::has(AccessTokenCache::key($this->character_id)))->toBeFalse();
});

it('restores a deleted token for a guest whose grant has no scopes', function () {
    $this->refresh_token->delete();

    storeGrant($this->character_id, 'login', [], onlyIfWidening: true);

    expect(storedRefreshToken($this->character_id))->toBe('login-refresh');
});

it('announces gained scopes only', function (array $scopes, ?array $gained) {
    $this->refresh_token->update(['scopes' => ['a', 'b']]);
    Event::fake([EsiScopesChanged::class]);

    storeGrant($this->character_id, 'login', $scopes);

    $gained === null
        ? Event::assertNotDispatched(EsiScopesChanged::class)
        : Event::assertDispatched(EsiScopesChanged::class, fn (EsiScopesChanged $event) => $event->characterId === $this->character_id
            && $event->gainedScopes === $gained);
    Event::assertDispatchedTimes(EsiScopesChanged::class, $gained === null ? 0 : 1);
    expect(RefreshToken::findOrFail($this->character_id)->scopes)->toBe($scopes);
})->with([
    'widened' => [['a', 'b', 'c'], ['c']],
    'same' => [['b', 'a'], null],
    'narrowed' => [['a'], null],
]);

it('treats every scope of a restored token as gained', function () {
    $this->refresh_token->update(['scopes' => ['a']]);
    $this->refresh_token->delete();
    Event::fake([EsiScopesChanged::class]);

    storeGrant($this->character_id, 'login', ['a'], onlyIfWidening: true);

    Event::assertDispatched(EsiScopesChanged::class, fn (EsiScopesChanged $event) => $event->gainedScopes === ['a']);
    expect(storedRefreshToken($this->character_id))->toBe('login-refresh');
});

it('does not announce scopes or change them on a refresh', function () {
    Event::fake([EsiScopesChanged::class]);
    $scopes = $this->refresh_token->scopes;
    FakeCcp::fake(fn () => FakeCcp::granted('rotated-refresh', FakeCcp::accessToken()));

    accessToken($this->character_id);

    Event::assertNotDispatched(EsiScopesChanged::class);
    expect(RefreshToken::findOrFail($this->character_id)->scopes)->toBe($scopes);
});

it('announces scopes only after the transaction committed', function () {
    $announced = 0;
    Event::listen(EsiScopesChanged::class, function () use (&$announced) {
        $announced++;
    });

    DB::transaction(function () use (&$announced) {
        storeGrant($this->character_id, 'login', ['new']);
        expect($announced)->toBe(0);
    });

    expect($announced)->toBe(1);
});

it('starts a new grant with a clean failure count', function () {
    $throttle = resolve(InvalidTokenThrottleService::class);
    foreach (range(1, InvalidTokenThrottleService::MAX_FAILURES - 1) as $ignored) {
        $throttle->hit($this->character_id);
    }

    storeGrant($this->character_id, 'login');

    expect($throttle->hit($this->character_id))->toBeFalse();
});

it('shows no token in the text of any exception', function (Closure $response) {
    // Traces print string arguments up to 15 characters, so a short token would show up.
    $ignore_args = ini_set('zend.exception_ignore_args', '0');
    $this->refresh_token->update(['refresh_token' => 'short-old']);
    $access_token = FakeCcp::accessToken().'x';
    FakeCcp::fake(fn () => $response($access_token));

    try {
        accessToken($this->character_id);
        $this->fail('The refresh succeeded.');
    } catch (InvalidRefreshTokenException|RequestFailedException|EsiTransportException|UnexpectedValueException $exception) {
        [, $payload, $signature] = explode('.', $access_token);

        expect((string) $exception)->not->toContain('short-old')
            ->not->toContain('short-new')
            ->not->toContain($payload)
            ->not->toContain($signature);
    } finally {
        ini_set('zend.exception_ignore_args', $ignore_args);
    }
})->with([
    'invalid grant' => [fn () => FakeCcp::rejected(400, 'invalid_grant')],
    'server error' => [fn () => FakeCcp::rejected(500, 'server_error')],
    'unreachable' => [fn () => throw new ConnectException('timed out', new Request('POST', 'token'))],
    'failed verification' => [fn (string $access_token) => FakeCcp::granted('short-new', $access_token)],
]);

it('drops the previous access token and still announces scopes when Redis fails during a login', function () {
    Exceptions::fake();
    Event::fake([EsiScopesChanged::class]);
    storeGrant($this->character_id, 'narrow', []);
    failAccessTokenWrites();
    $this->mock(InvalidTokenThrottleService::class)->shouldReceive('clear')->andThrow(new RedisException('went away'));

    storeGrant($this->character_id, 'wide', ['gained']);

    expect(Cache::has(AccessTokenCache::key($this->character_id)))->toBeFalse()
        ->and(storedRefreshToken($this->character_id))->toBe('wide-refresh');
    Event::assertDispatchedTimes(EsiScopesChanged::class, 1);
});
