<?php

use App\Upgrade\PostUpgradeTask;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;
use Seatplus\Eveapi\Jobs\Seatplus\SdeImportJob;
use Spatie\Permission\PermissionRegistrar;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    config()->set('cache.stores.file.path', storage_path('framework/cache/upgrade-'.getmypid()));
    $this->suiteDatabase = config('database.connections.pgsql.database');
    createUpgradeDatabase();
    useDatabase(upgradeDatabase());
    useImage('5.2.0');
});

afterEach(function () {
    dropUpgradeDatabase();
    File::deleteDirectory(storage_path('framework/cache/upgrade-'.getmypid()));
});

class RecordingTask implements PostUpgradeTask
{
    public static int $runs = 0;

    public static bool $fails = false;

    public function run(): void
    {
        self::$runs++;

        throw_if(self::$fails, RuntimeException::class, 'This task is broken.');
    }
}

function expectRefusal(string $message, array $arguments = []): void
{
    $before = databaseState();

    test()->artisan('seatplus:upgrade', ['--force' => true, ...$arguments])
        ->expectsOutputToContain($message)
        ->assertExitCode(1);

    expect(databaseState())->toEqual($before);
}

it('installs a fresh database and does nothing the second time', function () {
    $this->artisan('seatplus:upgrade', ['--force' => true])->expectsOutputToContain('is now on 5.2.0')->assertExitCode(0);

    $installation = DB::table('seatplus_installation')->sole();
    expect($installation->current_version)->toBe('5.2.0')
        ->and($installation->previous_version)->toBeNull()
        ->and(Schema::hasTable('schedules'))->toBeTrue();

    $this->artisan('seatplus:upgrade', ['--force' => true])->expectsOutputToContain('already on 5.2.0')->assertExitCode(0);
    expect(DB::table('seatplus_installation')->sole())->toEqual($installation);
});

it('upgrades and remembers the previous version', function (string $installed, string $image) {
    config()->set('upgrade.min_upgrade_from', '5.2.0-rc.1');
    recordInstallation($installed);
    useImage($image);

    $this->artisan('seatplus:upgrade', ['--force' => true])->assertExitCode(0);

    expect(DB::table('seatplus_installation')->sole())
        ->current_version->toBe($image)
        ->previous_version->toBe($installed);
})->with([
    'release candidate to release' => ['5.2.0-rc.1', '5.2.0'],
    'next major' => ['5.9.0', '6.0.0'],
    'untagged builds' => ['dev-aaaaaaa', 'dev-bbbbbbb'],
    'a developer switching to a release' => ['dev-main', '5.2.0'],
    'a developer leaving a release' => ['5.2.0', 'dev-main'],
]);

it('queues the first import of the static data exactly once', function (?string $installed) {
    if ($installed !== null) {
        recordInstallation($installed);
    }
    useImage('5.3.0');

    $this->artisan('seatplus:upgrade', ['--force' => true])->assertExitCode(0);
    Queue::assertPushedTimes(SdeImportJob::class, 1);

    useImage('5.3.1');
    $this->artisan('seatplus:upgrade', ['--force' => true])->assertExitCode(0);
    Queue::assertNotPushed(SdeImportJob::class);
})->with([
    'new installation' => [null],
    'existing installation' => ['5.2.3'],
]);

it('schedules the role sync exactly once', function (?string $expression, string $expected) {
    $entries = fn (): array => DB::table('schedules')->where('job', 'Seatplus\Auth\Jobs\RoleMemberSync')->pluck('expression')->all();
    $this->artisan('seatplus:upgrade', ['--force' => true])->assertExitCode(0);
    expect($entries())->toBe(['0 * * * *']);

    DB::table('migrations')->where('migration', 'like', '%_schedule_role_member_sync')->delete();
    DB::table('schedules')->where('job', 'Seatplus\Auth\Jobs\RoleMemberSync')->delete();
    if ($expression !== null) {
        DB::table('schedules')->insert(['job' => 'Seatplus\Auth\Jobs\RoleMemberSync', 'expression' => $expression]);
    }
    useImage('5.2.1');
    $this->artisan('seatplus:upgrade', ['--force' => true])->assertExitCode(0);

    expect($entries())->toBe([$expected]);
})->with([
    'upgrade without an entry' => [null, '0 * * * *'],
    'upgrade with an entry of the admin' => ['*/15 * * * *', '*/15 * * * *'],
]);

it('refuses a missing or invalid APP_KEY', function (?string $key) {
    config()->set('app.key', $key);

    expectRefusal('APP_KEY');
})->with([null, '', 'too-short', 'base64:dG9vLXNob3J0']);

it('refuses a database driver other than Postgres', function () {
    config()->set('database.default', 'sqlite');

    $this->artisan('seatplus:upgrade', ['--force' => true])->expectsOutputToContain('PostgreSQL')->assertExitCode(1);

    config()->set('database.default', 'pgsql');
});

it('waits a limited time for the database', function () {
    Sleep::fake(syncWithCarbon: true);
    config()->set('database.connections.pgsql.port', 1);
    DB::purge('pgsql');

    $this->artisan('seatplus:upgrade', ['--force' => true, '--wait' => 5])->expectsOutputToContain('not reachable after 5 seconds')->assertExitCode(1);

    Sleep::assertSleptTimes(5);
    config()->set('database.connections.pgsql.port', env('DB_PORT', 5432));
    DB::purge('pgsql');
});

it('refuses an installation it cannot upgrade', function (string $installed, string $image, string $message) {
    recordInstallation($installed);
    useImage($image);
    config()->set('upgrade.min_upgrade_from', '5.2.0-rc.1');

    expectRefusal($message);
})->with([
    'downgrade' => ['5.3.0', '5.2.0', 'cannot be downgraded'],
    'downgrade to a release candidate' => ['5.2.0', '5.2.0-rc.1', 'cannot be downgraded'],
    'skipped major' => ['5.9.0', '7.0.0', 'Upgrade to the last 6.x release first'],
    'older than min_upgrade_from' => ['5.2.0-beta.1', '5.2.0', 'at least 5.2.0-rc.1'],
]);

it('refuses to mix nightlies and releases in production', function (string $installed, string $image) {
    recordInstallation($installed);
    useImage($image);
    app()->detectEnvironment(fn (): string => 'production');

    expectRefusal("{$installed} and {$image} cannot be compared. Use a separate installation for nightlies.");
})->with([
    ['5.2.0', 'dev-bbbbbbb'],
    ['dev-aaaaaaa', '5.2.0'],
]);

it('requires the pre-upgrade step only from databases older than the named version', function (string $installed, ?string $preUpgradedTo, bool $refused) {
    recordInstallation($installed, $preUpgradedTo);
    useImage('5.4.1');
    config()->set('upgrade.requires_pre_upgrade', '5.4.0');

    if ($refused) {
        expectRefusal('seatplus:pre-upgrade --target=5.4.1');

        return;
    }

    $this->artisan('seatplus:upgrade', ['--force' => true])->assertExitCode(0);
})->with([
    'not done' => ['5.3.0', null, true],
    'done for an older version' => ['5.3.0', '5.3.5', true],
    'done' => ['5.3.0', '5.4.1', false],
    'no longer needed' => ['5.4.0', null, false],
]);

it('refuses a database that was installed before 5.2', function () {
    app('migrator')->getRepository()->createRepository();
    DB::table('migrations')->insert(['migration' => '2014_10_12_000000_create_users_table', 'batch' => 1]);

    expectRefusal('needs a fresh database');
});

it('finishes an aborted first install on the second run', function () {
    useImage('5.2.0', 'broken');
    expect(fn () => $this->artisan('seatplus:upgrade', ['--force' => true])->run())->toThrow(RuntimeException::class, 'This migration is broken.');
    expect(Schema::hasTable('upgrade_additive'))->toBeTrue()
        ->and(DB::table('seatplus_installation')->value('current_version'))->toBeNull();

    useImage('5.2.0', 'working');
    $this->artisan('seatplus:upgrade', ['--force' => true])->assertExitCode(0);

    expect(DB::table('upgrade_probe')->count())->toBe(1)
        ->and(DB::table('seatplus_installation')->value('current_version'))->toBe('5.2.0');
});

it('runs new migrations of an image with an unchanged version', function () {
    $this->artisan('seatplus:upgrade', ['--force' => true])->assertExitCode(0);

    useImage('5.2.0', 'working');
    $this->artisan('seatplus:upgrade', ['--force' => true])->assertExitCode(0);

    expect(Schema::hasTable('upgrade_probe'))->toBeTrue()
        ->and(DB::table('seatplus_installation')->value('previous_version'))->toBeNull();
});

it('resets the permission cache after a migration and before the post-upgrade tasks', function () {
    $this->artisan('seatplus:upgrade', ['--force' => true])->assertExitCode(0);
    $permissions = app(PermissionRegistrar::class);
    $isCached = fn (): bool => $permissions->getCacheRepository()->has($permissions->cacheKey);

    $permissions->getPermissions();
    $this->artisan('seatplus:upgrade', ['--force' => true])->expectsOutputToContain('already on')->assertExitCode(0);
    expect($isCached())->toBeTrue();

    $cachedDuringTask = null;
    app()->bind('observing-task', function () use ($isCached, &$cachedDuringTask) {
        $cachedDuringTask = $isCached();

        return new class implements PostUpgradeTask
        {
            public function run(): void {}
        };
    });
    config()->set('upgrade.tasks', ['5.2.0-observing' => 'observing-task']);
    $this->artisan('seatplus:upgrade', ['--force' => true])->assertExitCode(0);

    expect($cachedDuringTask)->toBeFalse();
});

it('empties the ESI cache, also for an image with the same version name', function () {
    foreach (['is now on 5.2.0', 'already on 5.2.0'] as $output) {
        Cache::store('file')->forever('esi-response', 'value');

        $this->artisan('seatplus:upgrade', ['--force' => true])->expectsOutputToContain($output)->assertExitCode(0);

        expect(Cache::store('file')->get('esi-response'))->toBeNull();
    }
});

it('finishes the upgrade and reports it when the permission cache is unreachable', function () {
    Exceptions::fake();
    config()->set('cache.stores.unreachable', ['driver' => 'redis', 'connection' => 'unreachable']);
    config()->set('database.redis.unreachable', ['host' => '127.0.0.1', 'port' => 1]);
    config()->set('permission.cache.store', 'unreachable');
    app()->forgetInstance('redis');
    app()->forgetInstance(PermissionRegistrar::class);

    $this->artisan('seatplus:upgrade', ['--force' => true])
        ->expectsOutputToContain('php artisan permission:cache-reset')
        ->assertExitCode(0);

    Exceptions::assertReported(RedisException::class);
    expect(DB::table('seatplus_installation')->value('current_version'))->toBe('5.2.0');
});

it('repeats only the post-upgrade tasks that did not finish and records the version last', function () {
    RecordingTask::$runs = 0;
    RecordingTask::$fails = true;
    $count = 0;
    app()->bind('finished-task', function () use (&$count) {
        $count++;

        return new class implements PostUpgradeTask
        {
            public function run(): void {}
        };
    });
    config()->set('upgrade.tasks', ['5.2.0-first' => 'finished-task', '5.2.0-second' => RecordingTask::class]);

    expect(fn () => $this->artisan('seatplus:upgrade', ['--force' => true])->run())->toThrow(RuntimeException::class, 'This task is broken.');
    expect(DB::table('seatplus_installation')->value('current_version'))->toBeNull();

    RecordingTask::$fails = false;
    $this->artisan('seatplus:upgrade', ['--force' => true])->assertExitCode(0);
    $this->artisan('seatplus:upgrade', ['--force' => true])->expectsOutputToContain('already on')->assertExitCode(0);

    expect($count)->toBe(1)
        ->and(RecordingTask::$runs)->toBe(2)
        ->and(DB::table('seatplus_installation')->value('current_version'))->toBe('5.2.0');
});
