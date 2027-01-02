<?php

declare(strict_types=1);

/*
 * MIT License
 *
 * Copyright (c) 2019, 2020, 2021 Felix Huber
 *
 * Permission is hereby granted, free of charge, to any person obtaining a copy
 * of this software and associated documentation files (the "Software"), to deal
 * in the Software without restriction, including without limitation the rights
 * to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
 * copies of the Software, and to permit persons to whom the Software is
 * furnished to do so, subject to the following conditions:
 *
 * The above copyright notice and this permission notice shall be included in all
 * copies or substantial portions of the Software.
 *
 * THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
 * IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
 * FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
 * AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
 * LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
 * OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
 * SOFTWARE.
 */

namespace Seatplus\Eveapi;

use Cron\CronExpression;
use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\RequestOptions;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Laravel\Horizon\Horizon;
use RuntimeException;
use Seatplus\EsiClient\EsiClient;
use Seatplus\EsiClient\EsiConfiguration;
use Seatplus\Eveapi\Commands\CheckJobsCommand;
use Seatplus\Eveapi\Commands\ClearCache;
use Seatplus\Eveapi\Commands\SdeImportCommand;
use Seatplus\Eveapi\Commands\UpdateCharacterCommand;
use Seatplus\Eveapi\Enums\EveapiPermission;
use Seatplus\Eveapi\Events\EsiScopesChanged;
use Seatplus\Eveapi\Events\RefreshTokenCreated;
use Seatplus\Eveapi\Events\UniverseConstellationCreated;
use Seatplus\Eveapi\Events\UniverseSystemCreated;
use Seatplus\Eveapi\Jobs\Character\CharacterAffiliationJob;
use Seatplus\Eveapi\Listeners\DispatchGetConstellationById;
use Seatplus\Eveapi\Listeners\DispatchGetRegionById;
use Seatplus\Eveapi\Listeners\DispatchGetSystemJobSubscriber;
use Seatplus\Eveapi\Listeners\ReactOnEsiScopesChanged;
use Seatplus\Eveapi\Listeners\ReactOnFreshRefreshToken;
use Seatplus\Eveapi\Listeners\RecordFirstJobStart;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\RefreshToken;
use Seatplus\Eveapi\Models\Schedules;
use Seatplus\Eveapi\Models\Universe\Category;
use Seatplus\Eveapi\Models\Universe\Group;
use Seatplus\Eveapi\Models\Universe\Type;
use Seatplus\Eveapi\Observers\CategoryObserver;
use Seatplus\Eveapi\Observers\CharacterInfoObserver;
use Seatplus\Eveapi\Observers\GroupObserver;
use Seatplus\Eveapi\Observers\RefreshTokenObserver;
use Seatplus\Eveapi\Observers\TypeObserver;
use Seatplus\Eveapi\Services\Cache\PrefixedRedisStore;
use Seatplus\Eveapi\Services\Character\RefreshCharacterAffiliationsService;
use Seatplus\Eveapi\Services\Esi\AccessTokenProvider;
use Seatplus\Eveapi\Services\Esi\Cache\EsiCacheMiddleware;
use Seatplus\Eveapi\Services\Esi\Cache\ProcessedResponseStorage;
use Seatplus\Eveapi\Services\Esi\RecordingEsiClient;
use Seatplus\Eveapi\Services\Jobs\DeadBatchesService;
use Seatplus\Eveapi\Services\SeatplusVersion;
use Throwable;

class EveapiServiceProvider extends ServiceProvider
{
    public const array QUEUES = ['high', 'default', 'low'];

    public function boot(): void
    {
        $version = SeatplusVersion::current();
        $esiConfiguration = EsiConfiguration::getInstance();
        $userAgent = " seatplus/eveapi/{$version} +https://github.com/seatplus/eveapi";

        // The configuration outlives the application, and ESI answers 431 once repeated boots have made the header too long.
        if (! str_contains($esiConfiguration->httpUserAgent, $userAgent)) {
            $esiConfiguration->httpUserAgent .= $userAgent;
        }

        // Wire the esi-client logging config so its RotatingFileLogger writes alongside
        // the Laravel logs. Without this it falls back to its relative-path default
        // ('logs/'), which resolves to the process CWD (e.g. /workspace/logs) instead.
        $esiConfiguration->logger = config('eveapi.config.esi-client.logger');
        $esiConfiguration->logfileLocation = config('eveapi.config.esi-client.logfile_location');
        $esiConfiguration->loggerLevel = config('eveapi.config.esi-client.logger_level');

        $esiConfiguration->cacheMiddleware = EsiCacheMiddleware::class;

        Model::preventLazyLoading(! app()->isProduction());

        // Add Migrations
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations/');

        // Configure the queue dashboard
        $this->configureHorizon();

        // Add Horizon Snapshot schedule
        $this->addHorizonSnapshotSchedule();

        // Add Horizon terminate schedule
        $this->addHorizonTerminateSchedule();

        // Add other schedules
        $this->addSchedules();

        // Add event listeners
        $this->addEventListeners();

        // Add commands
        $this->addCommands();

        // Add Rate Limiters
        $this->addRateLimiters();
    }

    #[\Override]
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/eveapi.config.php', 'eveapi.config');

        $this->mergeConfigFrom(__DIR__.'/../config/eveapi.scopes.php', 'eveapi.scopes');

        $this->mergeConfigFrom(__DIR__.'/../config/eveapi.updateJobs.php', 'seatplus.updateJobs');

        $this->mergeConfigFrom(__DIR__.'/../config/eveapi.jobs.php', 'eveapi.jobs');

        // RecordingEsiClient extends EsiClient and overrides invoke() to record
        // X-Ratelimit-Remaining after every ESI call, activating EsiProactiveRateLimitMiddleware.
        // EsiJob::handle() is type-hinted as EsiClient; this binding transparently injects
        // RecordingEsiClient without touching any of the leaf job implementations.
        $this->app->bind(EsiClient::class, RecordingEsiClient::class);

        $this->app->singleton(ProcessedResponseStorage::class);

        // A refresh sends two requests, and both must end before AccessTokenCache's lock expires.
        $this->app->when(AccessTokenProvider::class)
            ->needs(Client::class)
            ->give(fn (): Client => new Client([
                RequestOptions::CONNECT_TIMEOUT => 3,
                RequestOptions::TIMEOUT => 8,
            ]));

        // Not in boot(), because another provider may resolve the store before that.
        $this->callAfterResolving('cache', fn () => $this->usePrefixedRedisStore());
    }

    private function usePrefixedRedisStore(): void
    {
        Cache::extend('redis', function (Application $app, array $config) {
            $connection = $config['connection'] ?? 'default';
            $store = new PrefixedRedisStore(
                $app->make('redis'),
                $config['prefix'] ?? config('cache.prefix'),
                $connection,
                config('cache.serializable_classes'),
            );

            return Cache::repository($store->setLockConnection($config['lock_connection'] ?? $connection), $config);
        });
    }

    /**
     * Configure Horizon.
     *
     * This includes the access rules for the dashboard, as
     * well as the number of workers to use for the job processor.
     */
    public function configureHorizon(): void
    {
        Horizon::auth(function (Request $request) {
            if (is_null($request->user())) {
                return false;
            }

            return $request->user()->can(EveapiPermission::QueueManager);
        });

        $workers = config('eveapi.config.queue.workers');

        $production = [
            'connection' => 'redis',
            // Only without balancing does Horizon work through the queues in the listed order.
            'balance' => false,
            'minProcesses' => 1,
            'tries' => 1,
            'nice' => 10, // Allowed values are between 0 and 19
            'timeout' => 900, // 15 minutes
            'maxTime' => 3600,
            'maxJobs' => 1000,
        ];

        // Configure the workers for SeAT plus.
        $horizonEnvironments = [
            'local' => [
                'seatplus-workers' => [
                    'connection' => 'redis',
                    'queue' => self::QUEUES,
                    'balance' => false,
                    'processes' => $workers,
                    'block_for' => 5,
                    'timeout' => 120, // 2 minutes
                    'tries' => 1, // a failing job lands in failed_jobs instead of retrying forever (Horizon defaults to unlimited)
                    'nice' => 10, // Allowed values are between 0 and 19
                    'maxTime' => 3600,
                    'maxJobs' => 1000,
                ],
            ],
            'production' => [
                'seatplus-high' => [
                    ...$production,
                    'queue' => ['high'],
                    'maxProcesses' => 1,
                ],
                'seatplus-workers' => [
                    ...$production,
                    'queue' => self::QUEUES,
                    'maxProcesses' => max(1, $workers - 1),
                ],
            ],
        ];

        // Set the environment configuration.
        config(['horizon.environments' => $horizonEnvironments]);

        // remove the default config worker
        config(['horizon.defaults' => []]);
    }

    private function addHorizonSnapshotSchedule(): void
    {
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('horizon:snapshot')->everyFiveMinutes();
        });
    }

    private function addHorizonTerminateSchedule(): void
    {
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('horizon:terminate')->hourly();
        });
    }

    private function addEventListeners(): void
    {
        resolve('events')->subscribe(DispatchGetSystemJobSubscriber::class);
        resolve('events')->listen(UniverseSystemCreated::class, DispatchGetConstellationById::class);
        resolve('events')->listen(UniverseConstellationCreated::class, DispatchGetRegionById::class);
        resolve('events')->listen(RefreshTokenCreated::class, ReactOnFreshRefreshToken::class);
        resolve('events')->listen(EsiScopesChanged::class, ReactOnEsiScopesChanged::class);
        resolve('events')->listen(JobProcessing::class, RecordFirstJobStart::class);

        Type::observe(TypeObserver::class);
        Group::observe(GroupObserver::class);
        Category::observe(CategoryObserver::class);

        // Character Observers
        CharacterInfo::observe(CharacterInfoObserver::class);
        RefreshToken::observe(RefreshTokenObserver::class);
    }

    private function addSchedules(): void
    {
        // Not while booting, because the application has to boot without a database.
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            try {
                DB::connection();
                if (! Schema::hasTable('schedules')) {
                    throw new Exception('Schema schedules does not exist');
                }
            } catch (Exception) {
                return;
            }

            Schedules::cursor()->each(fn (Schedules $entry) => $this->addSchedule($schedule, $entry));

            // Run Character Affiliation Job every five minutes to updated outdated affiliations.
            // $schedule->job(new CharacterAffiliationJob)->everyFiveMinutes();
            $schedule->call(new RefreshCharacterAffiliationsService)->everyFiveMinutes();

            // Cleanup Batches Table
            $schedule->command('queue:prune-batches')->daily();
            $schedule->call([new DeadBatchesService, 'prune'])->name('prune-dead-batches')->daily();
            $schedule->call([new DeadBatchesService, 'releaseCharacters'])->name('release-blocked-characters')->hourly();
        });
    }

    private function addSchedule(Schedule $schedule, Schedules $entry): void
    {
        try {
            // The job of a removed plugin keeps its entry.
            if (! class_exists($entry->job)) {
                return;
            }

            $job = new $entry->job;
            // Laravel parses the expression only when it looks for due events, and an invalid one would stop all of them.
            $expression = new CronExpression($entry->expression);

            $schedule->job($job)->cron((string) $expression);
        } catch (Throwable $exception) {
            // Never rethrown, because one broken plugin must not stop all other schedules.
            report(new RuntimeException("The schedule of the job [{$entry->job}] is broken and was skipped.", previous: $exception));
        }
    }

    private function addCommands(): void
    {
        $this->commands([
            ClearCache::class,
            CheckJobsCommand::class,
            SdeImportCommand::class,
            UpdateCharacterCommand::class,
        ]);
    }

    private function addRateLimiters(): void
    {
        RateLimiter::for(
            'corporation_batch',
            fn ($job) => Limit::perHour(1) // @pest-ignore-type
                ->by($job->corporationId ?? 'corporation_batch')
        );

        RateLimiter::for(
            'planned_character_updates',
            // Per clock minute, because a window of 60 seconds would drop a run that starts slightly early.
            fn () => Limit::perMinute(1)->by(now()->format('H:i'))
        );

        RateLimiter::for(
            'character_batch',
            function (object $job) { // @pest-ignore-type
                $characterId = $job->refreshToken?->character_id;
                $queueName = $job->queue;

                // if queue is high then we need no rate limiting
                return $queueName === 'high'
                    ? Limit::none()
                    : Limit::perHour(1)->by("character_batch_{$characterId}_{$queueName}");
            }
        );
    }
}
