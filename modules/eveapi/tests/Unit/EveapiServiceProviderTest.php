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
use Illuminate\Support\Facades\Exceptions;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\ProvisioningPlan;
use Laravel\Horizon\SupervisorOptions;
use Seatplus\Auth\Models\User;
use Seatplus\EsiClient\EsiConfiguration;
use Seatplus\Eveapi\Enums\EveapiPermission;
use Seatplus\Eveapi\EveapiServiceProvider;
use Seatplus\Eveapi\Jobs\EsiJob;
use Seatplus\Eveapi\Jobs\Seatplus\MaintenanceJob;
use Seatplus\Eveapi\Jobs\Seatplus\UpdateCharacter;
use Seatplus\Eveapi\Models\Schedules;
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
        $user = Mockery::mock(User::class, function ($mock) {
            $mock->shouldReceive('can')->with(EveapiPermission::QueueManager)->andReturn(true);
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
    expect(resolve(Schedule::class)->events())->toBeArray();
});

it('reports a broken schedule and keeps all others', function (string $job, string $expression, string $cause) {
    Exceptions::fake();
    $this->travelTo(today());
    Schedules::query()->delete();
    Schedules::query()->create(['job' => $job, 'expression' => $expression]);
    Schedules::query()->create(['job' => MaintenanceJob::class, 'expression' => '@daily']);

    $schedule = resolve(Schedule::class);

    expect($schedule->dueEvents(app())->firstWhere('description', MaintenanceJob::class)?->expression)->toBe('0 0 * * *')
        ->and(collect($schedule->events())->pluck('description'))
        ->not->toContain($job)
        ->toContain('prune-dead-batches', 'release-blocked-characters');

    Exceptions::assertReportedCount(1);
    Exceptions::assertReported(fn (RuntimeException $exception) => str_contains($exception->getMessage(), "[{$job}]")
        && $exception->getPrevious() instanceof $cause);
})->with([
    'required constructor argument' => [RateLimitedTestJob::class, '* * * * *', ArgumentCountError::class],
    'job that cannot be instantiated' => [EsiJob::class, '* * * * *', Error::class],
    'invalid cron expression' => [UpdateCharacter::class, 'every minute', InvalidArgumentException::class],
]);

it('ignores the schedule of a removed plugin without a report', function () {
    Exceptions::fake();
    Schedules::query()->create(['job' => 'Acme\\RemovedPlugin\\Jobs\\LogGreeting', 'expression' => '* * * * *']);

    expect(collect(resolve(Schedule::class)->events())->pluck('description'))
        ->not->toContain('Acme\\RemovedPlugin\\Jobs\\LogGreeting')
        ->toContain(UpdateCharacter::class);

    Exceptions::assertNothingReported();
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

it('gives production one worker for high and shares the others by priority', function (int $workers, int $shared) {
    config(['eveapi.config.queue.workers' => $workers]);
    new EveapiServiceProvider(app())->configureHorizon();

    $plan = new ProvisioningPlan('test', config('horizon.environments'), config('horizon.defaults'))->toSupervisorOptions()['production'];

    expect($plan)->toHaveCount(2)
        ->and($plan['seatplus-high'])
        ->queue->toBe('high')
        ->minProcesses->toBe(1)
        ->maxProcesses->toBe(1)
        ->and($plan['seatplus-workers'])
        ->queue->toBe('high,default,low')
        ->minProcesses->toBe(1)
        ->maxProcesses->toBe($shared)
        ->and(collect($plan)->every(fn (SupervisorOptions $options) => ! $options->balancing()))->toBeTrue();
})->with([
    'default' => [4, 3],
    'two workers' => [2, 1],
    'one worker' => [1, 1],
]);

it('keeps one supervisor in the local environment', function () {
    config(['eveapi.config.queue.workers' => 4]);
    new EveapiServiceProvider(app())->configureHorizon();

    $plan = new ProvisioningPlan('test', config('horizon.environments'), config('horizon.defaults'))->toSupervisorOptions()['local'];

    expect($plan)->toHaveCount(1)
        ->and($plan['seatplus-workers'])
        ->queue->toBe('high,default,low')
        ->maxProcesses->toBe(4);
});

function assertJobRanSuccessfully($testJob)
{
    $testJob::$handled = false;
    $instance = new CallQueuedHandler(new Dispatcher(app()), app());

    $job = Mockery::mock(Job::class, function ($mock) {
        $mock->shouldReceive('hasFailed')->once()->andReturn(false);
        $mock->shouldReceive('isReleased')->andReturn(false);
        $mock->shouldReceive('isDeletedOrReleased')->once()->andReturn(false);
        $mock->shouldReceive('delete')->once();
    });

    $instance->call($job, [
        'command' => serialize($testJob),
    ]);

    // @phpstan-ignore pest.expectation.impossible (call() runs the job)
    expect($testJob::$handled)->toBeTrue();
}

function assertJobWasReleased($testJob)
{
    $testJob::$handled = false;
    $instance = new CallQueuedHandler(new Dispatcher(app()), app());

    $job = Mockery::mock(Job::class, function ($mock) {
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
