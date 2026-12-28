<?php

use Illuminate\Bus\Dispatcher;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Request;
use Illuminate\Queue\CallQueuedHandler;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\RateLimitedWithRedis;
use Illuminate\Support\Facades\DB;
use Laravel\Horizon\Horizon;
use Seatplus\Auth\Models\User;
use Seatplus\EsiClient\EsiConfiguration;
use Seatplus\Eveapi\EveapiServiceProvider;
use Seatplus\Eveapi\Services\Esi\Cache\EsiCacheStrategy;

it('sets EVE-compliant user agent on boot', function () {
    EsiConfiguration::resetInstance();

    $serviceProvider = new EveapiServiceProvider(app());
    $serviceProvider->boot();

    $userAgent = EsiConfiguration::getInstance()->httpUserAgent;

    expect($userAgent)
        ->toContain('seatplus/eveapi/')
        ->toContain('+https://github.com/seatplus/eveapi');
});

it('adds its user agent only once when the application boots repeatedly', function () {
    EsiConfiguration::resetInstance();

    new EveapiServiceProvider(app())->boot();
    $userAgent = EsiConfiguration::getInstance()->httpUserAgent;

    new EveapiServiceProvider(app())->boot();

    expect(EsiConfiguration::getInstance()->httpUserAgent)
        ->toBe($userAgent)
        ->and(substr_count($userAgent, 'seatplus/eveapi/'))->toBe(1);
});

it('leaves the esi-client connection + compatibility date untouched', function () {
    EsiConfiguration::resetInstance();

    $defaults = new EsiConfiguration;

    $serviceProvider = new EveapiServiceProvider(app());
    $serviceProvider->boot();

    // eveapi must not override esi-client's connection or versioning config — the base
    // URL is fixed and the compatibility date is pinned to the installed esi-schema.
    expect(EsiConfiguration::getInstance())
        ->esiHost->toBe($defaults->esiHost)
        ->esiScheme->toBe($defaults->esiScheme)
        ->esiPort->toBe($defaults->esiPort)
        ->compatibilityDate->toBe($defaults->compatibilityDate);
});

it('caches ESI responses only through the strategy that keeps tokens out', function () {
    EsiConfiguration::resetInstance();

    new EveapiServiceProvider(app())->boot();

    expect(EsiConfiguration::getInstance()->getCacheMiddleware()->getCacheStorage())->toBeInstanceOf(EsiCacheStrategy::class);
});

it('tests horizon auth with user', function () {

    $serviceProvider = new EveapiServiceProvider(app());
    $serviceProvider->configureHorizon();

    $requestWithUser = new Request;
    $requestWithUser->setUserResolver(function () {
        $user = mock(User::class, function ($mock) {
            $mock->shouldReceive('can')->with('queue.manager')->andReturn(true);
        });

        return $user;
    });

    expect(Horizon::check($requestWithUser))->toBeTrue();
});

it('tests horizon auth without user', function () {

    $serviceProvider = new EveapiServiceProvider(app());
    $serviceProvider->configureHorizon();

    $requestWithoutUser = new Request;

    expect(Horizon::check($requestWithoutUser))->toBeFalse();
});

it('returns null when exception is caught', function () {

    // arrange

    DB::shouldReceive('connection')->andThrow(new Exception('Database connection error'));

    $serviceProvider = new EveapiServiceProvider(app());
    $serviceProvider->boot();

    // assert

    // expect no schedule to be added
    expect(app(Schedule::class)->events())->toBeArray();
});

it('has no limits for character_batch if queue is high', function () {

    // arrange

    $testClass = new RateLimitedTestJob(testCharacter()->refreshToken);
    $testClass->queue = 'high';

    assertJobRanSuccessfully($testClass);
    assertJobRanSuccessfully($testClass);
});

it('has limits for character_batch if queue is not high', function () {

    // arrange

    $testClass = new RateLimitedTestJob(testCharacter()->refreshToken);
    $testClass->queue = 'default';

    assertJobRanSuccessfully($testClass);
    assertJobWasReleased($testClass);
});

function assertJobRanSuccessfully($testJob)
{
    $testJob::$handled = false;
    $instance = new CallQueuedHandler(new Dispatcher(app()), app());

    $job = mock(Job::class, function ($mock) {
        $mock->shouldReceive('hasFailed')->once()->andReturn(false);
        $mock->shouldReceive('isReleased')->andReturn(false);
        $mock->shouldReceive('isDeletedOrReleased')->once()->andReturn(false);
        $mock->shouldReceive('delete')->once();
    });

    $instance->call($job, [
        'command' => serialize($testJob),
    ]);

    expect($testJob::$handled)->toBeTrue();
}

function assertJobWasReleased($testJob)
{
    $testJob::$handled = false;
    $instance = new CallQueuedHandler(new Dispatcher(app()), app());

    $job = mock(Job::class, function ($mock) {
        $mock->shouldReceive('hasFailed')->once()->andReturn(false);
        $mock->shouldReceive('release');
        $mock->shouldReceive('isReleased')->andReturn(true);
        $mock->shouldReceive('isDeletedOrReleased')->once()->andReturn(true);
    });

    $instance->call($job, [
        'command' => serialize($testJob),
    ]);

    expect($testJob::$handled)->toBeFalse();
}

class RateLimitedTestJob
{
    use InteractsWithQueue, Queueable;

    public static $handled = false;

    public function __construct(public $refreshToken) {}

    public function handle()
    {
        static::$handled = true;
    }

    public function middleware()
    {
        return [new RateLimitedWithRedis('character_batch')];
    }
}
