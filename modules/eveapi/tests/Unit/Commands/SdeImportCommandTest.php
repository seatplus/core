<?php

use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Seatplus\Eveapi\Jobs\Seatplus\MaintenanceJob;
use Seatplus\Eveapi\Jobs\Seatplus\SdeImportJob;
use Seatplus\Eveapi\Jobs\Seatplus\UpdateCharacter;
use Seatplus\Eveapi\Jobs\Seatplus\UpdateCorporation;
use Seatplus\Eveapi\Models\Schedules;
use Seatplus\Eveapi\Models\Universe\Category;
use Seatplus\Eveapi\Models\Universe\Constellation;
use Seatplus\Eveapi\Models\Universe\Group;
use Seatplus\Eveapi\Models\Universe\Region;
use Seatplus\Eveapi\Models\Universe\System;
use Seatplus\Eveapi\Models\Universe\Type;
use Seatplus\Eveapi\Services\Sde\SdeClient;
use Seatplus\Eveapi\Services\Sde\SdeImportState;

/** @return array<string, list<array<string, mixed>>> */
function sdeRows(): array
{
    return [
        'categories' => [
            ['categoryID' => 6, 'name' => ['de' => 'Schiff', 'en' => 'Ship'], 'published' => true],
            ['categoryID' => 7, 'name' => ['de' => 'Modul', 'en' => 'Module'], 'published' => false],
        ],
        'groups' => [['groupID' => 25, 'categoryID' => 6, 'name' => ['en' => 'Frigate'], 'published' => true]],
        'types' => [['typeID' => 587, 'groupID' => 25, 'name' => ['en' => 'Rifter'], 'description' => ['en' => 'Fast Minmatar frigate.'], 'published' => true]],
        'mapRegions' => [['regionID' => 10000002, 'name' => ['en' => 'The Forge'], 'description' => ['en' => 'Jita region.']]],
        'mapConstellations' => [['constellationID' => 20000020, 'regionID' => 10000002, 'name' => ['en' => 'Kimotoro']]],
        'mapSolarSystems' => [['solarSystemID' => 30000142, 'constellationID' => 20000020, 'name' => ['en' => 'Jita'], 'securityClass' => 'B', 'securityStatus' => 0.9459]],
    ];
}

/**
 * @param  array<string, string>  $files  replaces the content of these tables
 * @param  array<string, string|null>  $versions  replaces the version of these tables, null removes the table
 */
function fakeSde(array $files = [], array $versions = []): void
{
    $base = 'https://sde.evetech.net/tranquility';
    $tables = [];
    $responses = [];

    foreach (sdeRows() as $table => $rows) {
        $url = "{$base}/20261217T111834Z/{$table}.jsonl";
        $tables[$table] = ['version' => array_key_exists($table, $versions) ? $versions[$table] : 'v1', 'jsonl' => ['url' => $url]];
        $responses[$url] = Http::response($files[$table] ?? gzencode(implode("\n", array_map(json_encode(...), $rows))));
    }

    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake([
        "{$base}/latest/" => Http::response(['release' => '20261217T111834Z', 'releaseDate' => '2026-12-17T11:18:34Z', 'tables' => array_filter($tables, fn (array $table): bool => $table['version'] !== null)]),
        ...$responses,
    ]);
}

/** @return list<string> */
function downloadedSdeTables(): array
{
    return Http::recorded(fn (Request $request): bool => str_ends_with($request->url(), '.jsonl'))
        ->map(fn (array $exchange): string => basename($exchange[0]->url(), '.jsonl'))
        ->values()
        ->all();
}

it('imports all SDE entities and remembers the release', function () {
    $this->freezeSecond();
    fakeSde();

    $this->artisan('seatplus:sde-import')->assertExitCode(0);

    expect(Category::find(6))->not->toBeNull()
        ->and(Category::find(6)->name)->toBe('Ship')
        ->and(Category::find(6)->published)->toBeTrue()
        ->and(Category::find(7)->published)->toBeFalse();

    expect(Group::find(25))->not->toBeNull()
        ->and(Group::find(25)->name)->toBe('Frigate')
        ->and(Group::find(25)->category_id)->toBe(6);

    expect(Type::find(587))->not->toBeNull()
        ->and(Type::find(587)->name)->toBe('Rifter')
        ->and(Type::find(587)->group_id)->toBe(25);

    expect(Region::find(10000002))->not->toBeNull()
        ->and(Region::find(10000002)->name)->toBe('The Forge');

    expect(Constellation::find(20000020))->not->toBeNull()
        ->and(Constellation::find(20000020)->region_id)->toBe(10000002);

    expect(System::find(30000142))->not->toBeNull()
        ->and(System::find(30000142)->name)->toBe('Jita')
        ->and(System::find(30000142)->security_class)->toBe('B')
        ->and(System::find(30000142)->security_status)->toBe(0.9459)
        ->and(System::find(30000142)->constellation_id)->toBe(20000020);

    expect((new SdeImportState)->lastImport())->toBe([
        'release' => '20261217T111834Z',
        'released_at' => '2026-12-17T11:18:34Z',
        'imported_at' => now()->toIso8601String(),
    ]);
});

it('upserts existing records on re-import', function () {
    fakeSde();
    $this->artisan('seatplus:sde-import')->assertExitCode(0);

    fakeSde(['categories' => json_encode(['categoryID' => 6, 'name' => ['en' => 'Starship'], 'published' => true])], ['categories' => 'v2']);
    $this->artisan('seatplus:sde-import')->assertExitCode(0);

    expect(Category::count())->toBe(2)
        ->and(Category::find(6)->name)->toBe('Starship')
        ->and(Region::count())->toBe(1);
});

it('downloads only the tables that changed', function (array $versions, array $options, array $downloaded) {
    fakeSde();
    $this->artisan('seatplus:sde-import')->assertExitCode(0);

    fakeSde(versions: $versions);
    $this->artisan('seatplus:sde-import', $options)->assertExitCode(0);

    expect(downloadedSdeTables())->toBe($downloaded);
})->with([
    'nothing' => [[], [], []],
    'one table' => [['types' => 'v2'], [], ['types']],
    'nothing, but forced' => [[], ['--force' => true], SdeClient::TABLES],
]);

it('fails without remembering the release', function (Closure $fake, string $message) {
    $fake();
    $files = fn (): array => glob(sys_get_temp_dir().'/sde_*') ?: [];
    $before = $files();

    expect(fn () => Artisan::call('seatplus:sde-import'))->toThrow($message);

    expect((new SdeImportState)->lastImport())->toBeNull()
        ->and($files())->toBe($before);
})->with([
    'the service is down' => [fn () => Http::fake(['*' => Http::response('', 503)]), '503'],
    'a table is missing' => [fn () => fakeSde(versions: ['groups' => null]), 'does not contain the table groups'],
    'a table is empty' => [fn () => fakeSde(['groups' => '']), 'The table groups is empty.'],
    'a table is not JSON' => [fn () => fakeSde(['groups' => 'this is not json']), 'The table groups is empty.'],
]);

it('skips empty and non-json lines in jsonl without error', function () {
    // empty line + invalid JSON line + valid record
    fakeSde(['categories' => "\n"
        ."not valid json at all\n"
        .json_encode(['categoryID' => 6, 'name' => ['en' => 'Ship'], 'published' => true])."\n"]);

    $this->artisan('seatplus:sde-import')->assertExitCode(0);

    expect(Category::sole())->category_id->toBe(6)->name->toBe('Ship');
});

it('flushes in chunks when more than 500 records are imported', function (int $count) {
    fakeSde(['categories' => collect(range(1, $count))
        ->map(fn (int $id): string => json_encode(['categoryID' => $id, 'name' => ['en' => "Category {$id}"], 'published' => true]))
        ->implode("\n")]);

    $this->artisan('seatplus:sde-import')->assertExitCode(0);

    expect(Category::count())->toBe($count);
})->with(['exactly one chunk' => 500, 'one more' => 501]);

it('seeds the SDE import schedule without importing on migration', function () {
    Queue::fake();

    Schedules::query()->delete();

    (require __DIR__.'/../../../database/migrations/0001_01_01_100015_seed_default_schedules.php')->up();

    // Registers the weekly cadence but must not trigger the import itself — dispatching a
    // queued job at migrate time would make a fresh install (and CI's migrate:fresh) depend
    // on Horizon and download the SDE as a side effect.
    expect(Schedules::where('job', SdeImportJob::class)->sole()->expression)->toBe('0 0 * * 0');
    Queue::assertNothingPushed();
});

it('seeds only schedules whose job exists', function () {
    expect(Schedules::pluck('expression', 'job')->all())->toEqual([
        UpdateCharacter::class => '* * * * *',
        UpdateCorporation::class => '* * * * *',
        MaintenanceJob::class => '0 0 * * *',
        SdeImportJob::class => '0 0 * * 0',
    ])->and(Schedules::pluck('job')->every(fn (string $job): bool => class_exists($job)))->toBeTrue();
});

it('sets the schedule of the character updates to every minute', function (string $expression) {
    Schedules::where('job', UpdateCharacter::class)->update(['expression' => $expression]);
    $others = Schedules::where('job', '!=', UpdateCharacter::class)->pluck('expression', 'job')->all();

    (require __DIR__.'/../../../database/migrations/2026_12_28_000000_update_characters_every_minute.php')->up();

    expect(Schedules::where('job', UpdateCharacter::class)->sole()->expression)->toBe('* * * * *')
        ->and(Schedules::where('job', '!=', UpdateCharacter::class)->pluck('expression', 'job')->all())->toBe($others);
})->with(['seeded' => '*/30 * * * *', 'own expression' => '0 */3 * * *']);
