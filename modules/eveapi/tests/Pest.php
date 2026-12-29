<?php

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "uses()" function to bind a different classes or traits.
|
*/

/** @link https://pestphp.com/docs/underlying-test-case */

use Faker\Factory;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Queue\Console\WorkCommand;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Mockery\MockInterface;
use Seatplus\EsiSchema\Contracts\EsiRawResponse;
use Seatplus\EsiSchema\EsiResult;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\RefreshToken;
use Seatplus\Eveapi\Services\Cache\PrefixedRedisStore;
use Seatplus\Eveapi\Services\Esi\AccessTokenProvider;
use Seatplus\Eveapi\Tests\TestCase;

uses(TestCase::class)->in('Unit', 'Integration', 'Jobs');
// uses(\Illuminate\Foundation\Testing\LazilyRefreshDatabase::class)->in('Unit', 'Integration', 'Jobs');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

/** @link https://pestphp.com/docs/expectations#custom-expectations */

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function faker()
{
    return Factory::create();
}

function makeEsiResult(mixed $data, bool $isCachedLoad = false, int $pages = 1): EsiResult
{
    return new EsiResult(data: $data, pages: $pages, isCachedLoad: $isCachedLoad);
}

function clearTestRedis(): void
{
    foreach (['default', 'cache', 'horizon'] as $connection) {
        new PrefixedRedisStore(resolve('redis'), '', $connection)->flush();
    }
}

function mockTokenService(): void
{
    $mock = Mockery::mock(AccessTokenProvider::class, function (MockInterface $mock) {
        $mock->shouldReceive('get')
            ->andReturn('access-token');
    });
    app()->instance(AccessTokenProvider::class, $mock);
}

function makeEsiRawResponse(mixed $result): EsiRawResponse
{
    if ($result instanceof EsiResult) {
        return new EsiRawResponse(
            data: $result->data,
            isCachedLoad: $result->isCachedLoad,
            pages: $result->pages,
            rateLimitRemaining: $result->rateLimitRemaining,
        );
    }

    $isCachedLoad = false;
    $pages = 1;
    $rateLimitRemaining = null;
    $data = $result;

    if (is_object($result)) {
        $isCachedLoad = $result->isCachedLoad ?? false;
        $pages = $result->pages ?? 1;
        $rateLimitRemaining = $result->rateLimitRemaining ?? null;
        $data = (object) collect(get_object_vars($result))
            ->except(['isCachedLoad', 'pages', 'rateLimitRemaining'])
            ->all();
    }

    return new EsiRawResponse(
        data: $data,
        isCachedLoad: $isCachedLoad,
        pages: $pages,
        rateLimitRemaining: $rateLimitRemaining,
    );
}

function mockEsiTransport(MockInterface $esi, mixed $result): void
{
    $esi->shouldReceive('withToken')->andReturnSelf();
    $esi->shouldReceive('assertScope')->andReturnNull();

    if ($result instanceof Throwable) {
        $esi->shouldReceive('invoke')->andThrow($result);

        return;
    }

    $esi->shouldReceive('invoke')->andReturn(makeEsiRawResponse($result));
}

function testCharacter()
{
    return CharacterInfo::first();
}

function updateRefreshTokenScopes(RefreshToken $refreshToken, array $scopes): RefreshToken
{
    $refreshToken->scopes = $scopes;

    return $refreshToken;
}

function updateCharacterRoles(array $roles)
{
    $characterRoles = testCharacter()->roles;

    $characterRoles->roles = $roles;
    $characterRoles->save();
}

/** The test case fakes the queue; tests with a real worker need the jobs and locks in Redis. */
function useRedisQueue(): void
{
    config(['queue.default' => 'redis', 'cache.default' => 'redis']);

    foreach (['queue', 'queue.worker', 'cache.store', WorkCommand::class] as $abstract) {
        app()->forgetInstance($abstract);
    }

    resolve(Kernel::class)->setArtisan(null);
    Queue::clearResolvedInstance('queue');
}

function workOnce(): void
{
    Artisan::call('queue:work', ['connection' => 'redis', '--once' => true, '--queue' => 'default', '--sleep' => 0]);
}
