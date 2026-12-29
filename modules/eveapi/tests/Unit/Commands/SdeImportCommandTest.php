<?php

use Illuminate\Support\Facades\File;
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

function buildTestSdeZip(): string
{
    $zipPath = tempnam(sys_get_temp_dir(), 'sde_test_').'.zip';

    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

    $categories = [
        json_encode(['_key' => 6, 'name' => ['en' => 'Ship'], 'published' => true]),
        json_encode(['_key' => 7, 'name' => ['en' => 'Module'], 'published' => false]),
    ];
    $zip->addFromString('categories.jsonl', implode("\n", $categories));

    $groups = [
        json_encode(['_key' => 25, 'categoryID' => 6, 'name' => ['en' => 'Frigate'], 'published' => true]),
    ];
    $zip->addFromString('groups.jsonl', implode("\n", $groups));

    $types = [
        json_encode(['_key' => 587, 'groupID' => 25, 'name' => ['en' => 'Rifter'], 'description' => ['en' => 'Fast Minmatar frigate.'], 'published' => true]),
    ];
    $zip->addFromString('types.jsonl', implode("\n", $types));

    $regions = [
        json_encode(['_key' => 10000002, 'name' => ['en' => 'The Forge'], 'description' => ['en' => 'Jita region.']]),
    ];
    $zip->addFromString('mapRegions.jsonl', implode("\n", $regions));

    $constellations = [
        json_encode(['_key' => 20000020, 'regionID' => 10000002, 'name' => ['en' => 'Kimotoro']]),
    ];
    $zip->addFromString('mapConstellations.jsonl', implode("\n", $constellations));

    $systems = [
        json_encode(['_key' => 30000142, 'constellationID' => 20000020, 'name' => ['en' => 'Jita'], 'securityClass' => 'B', 'securityStatus' => 0.9459]),
    ];
    $zip->addFromString('mapSolarSystems.jsonl', implode("\n", $systems));

    $zip->close();

    return $zipPath;
}

it('imports all SDE entities from a local zip', function () {
    $zipPath = buildTestSdeZip();

    try {
        $this->artisan('seatplus:sde-import', ['--source' => $zipPath])
            ->assertExitCode(0);
    } finally {
        File::delete($zipPath);
    }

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
});

it('upserts existing records on re-import', function () {
    $zipPath = buildTestSdeZip();

    try {
        $this->artisan('seatplus:sde-import', ['--source' => $zipPath]);
        $this->artisan('seatplus:sde-import', ['--source' => $zipPath])
            ->assertExitCode(0);
    } finally {
        File::delete($zipPath);
    }

    expect(Category::count())->toBe(2)
        ->and(Region::count())->toBe(1);
});

it('skips missing jsonl files with a warning', function () {
    $zipPath = tempnam(sys_get_temp_dir(), 'sde_empty_').'.zip';

    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('categories.jsonl', '');
    $zip->close();

    try {
        $this->artisan('seatplus:sde-import', ['--source' => $zipPath])
            ->assertExitCode(0);
    } finally {
        File::delete($zipPath);
    }

    expect(Category::count())->toBe(0)
        ->and(Group::count())->toBe(0);
});

it('downloads and imports SDE from CCP URL when no source given', function () {
    $zipPath = buildTestSdeZip();
    $zipBody = file_get_contents($zipPath);
    File::delete($zipPath);

    Http::fake([
        '*' => Http::response($zipBody, 200),
    ]);

    $this->artisan('seatplus:sde-import')
        ->assertExitCode(0);

    expect(Category::find(6))->not->toBeNull();
    expect(Region::find(10000002))->not->toBeNull();
});

it('fails when download returns an HTTP error', function () {
    Http::fake([
        '*' => Http::response('', 503),
    ]);

    $this->artisan('seatplus:sde-import')
        ->assertExitCode(1);
});

it('fails when source is not a valid zip file', function () {
    $tmpFile = tempnam(sys_get_temp_dir(), 'notazip_').'.zip';
    file_put_contents($tmpFile, 'this is not a zip file');

    try {
        $this->artisan('seatplus:sde-import', ['--source' => $tmpFile])
            ->assertExitCode(1);
    } finally {
        File::delete($tmpFile);
    }
});

it('skips empty and non-json lines in jsonl without error', function () {
    $zipPath = tempnam(sys_get_temp_dir(), 'sde_dirty_').'.zip';

    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

    // empty line + invalid JSON line + valid record
    $content = "\n"
        ."not valid json at all\n"
        .json_encode(['_key' => 6, 'name' => ['en' => 'Ship'], 'published' => true])."\n";
    $zip->addFromString('categories.jsonl', $content);

    $zip->close();

    try {
        $this->artisan('seatplus:sde-import', ['--source' => $zipPath])
            ->assertExitCode(0);
    } finally {
        File::delete($zipPath);
    }

    expect(Category::find(6))->not->toBeNull()
        ->and(Category::find(6)->name)->toBe('Ship');
});

it('flushes in chunks when more than 500 records are imported', function () {
    $zipPath = tempnam(sys_get_temp_dir(), 'sde_big_').'.zip';

    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

    // 501 records — crosses the CHUNK_SIZE=500 flush boundary
    $lines = [];
    for ($i = 1; $i <= 501; $i++) {
        $lines[] = json_encode(['_key' => $i, 'name' => ['en' => "Category {$i}"], 'published' => true]);
    }
    $zip->addFromString('categories.jsonl', implode("\n", $lines));

    $zip->close();

    try {
        $this->artisan('seatplus:sde-import', ['--source' => $zipPath])
            ->assertExitCode(0);
    } finally {
        File::delete($zipPath);
    }

    expect(Category::count())->toBe(501);
});

it('removes nested subdirectories during cleanup', function () {
    $zipPath = tempnam(sys_get_temp_dir(), 'sde_subdir_').'.zip';

    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

    $zip->addFromString('categories.jsonl',
        json_encode(['_key' => 6, 'name' => ['en' => 'Ship'], 'published' => true])
    );
    // Add a file inside a subdirectory — forces removeDirectory() recursion
    $zip->addFromString('subdir/extra.txt', 'ignored');

    $zip->close();

    try {
        $this->artisan('seatplus:sde-import', ['--source' => $zipPath])
            ->assertExitCode(0);
    } finally {
        File::delete($zipPath);
    }

    expect(Category::find(6))->not->toBeNull();
});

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
