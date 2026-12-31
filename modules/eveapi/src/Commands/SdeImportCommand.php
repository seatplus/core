<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Seatplus\Eveapi\Models\Universe\Category;
use Seatplus\Eveapi\Models\Universe\Constellation;
use Seatplus\Eveapi\Models\Universe\Group;
use Seatplus\Eveapi\Models\Universe\Region;
use Seatplus\Eveapi\Models\Universe\System;
use Seatplus\Eveapi\Models\Universe\Type;
use Seatplus\Eveapi\Services\Sde\SdeClient;
use Seatplus\Eveapi\Services\Sde\SdeImportState;

class SdeImportCommand extends Command
{
    protected $signature = 'seatplus:sde-import {--force : Import unchanged tables too}';

    protected $description = 'Import EVE Online static data (categories, groups, types, regions, constellations, systems) from the CCP SDE.';

    private const int CHUNK_SIZE = 500;

    public function handle(SdeClient $client, SdeImportState $state): int
    {
        $release = $client->latestRelease();
        $changed = $this->option('force') ? $release->tables : $release->tablesChangedSince($state->importedVersions());

        foreach ($changed as $table => ['url' => $url]) {
            $path = sys_get_temp_dir().'/sde_'.str()->uuid();

            try {
                $client->download($url, $path);
                $this->line("{$table}: {$this->import($table, $path)}");
            } finally {
                File::delete($path);
            }
        }

        $state->recordImport($release);
        $this->info($changed === [] ? "The static data is already on release {$release->name}." : "Imported release {$release->name}.");

        return self::SUCCESS;
    }

    private function import(string $table, string $path): int
    {
        // Opens uncompressed files as well.
        $handle = gzopen($path, 'r');

        if ($handle === false) {
            throw new RuntimeException("The file of the table {$table} cannot be opened."); // @codeCoverageIgnore
        }

        $chunk = [];
        $total = 0;

        try {
            while (($line = gzgets($handle)) !== false) {
                $row = json_decode($line, true);

                if (! is_array($row)) {
                    continue;
                }

                $chunk[] = $this->record($table, $row);
                $total++;

                if (count($chunk) >= self::CHUNK_SIZE) {
                    $this->upsert($table, $chunk);
                    $chunk = [];
                }
            }
        } finally {
            gzclose($handle);
        }

        if ($total === 0) {
            throw new RuntimeException("The table {$table} is empty.");
        }

        $this->upsert($table, $chunk);

        return $total;
    }

    /** @param list<array<string, mixed>> $records */
    private function upsert(string $table, array $records): void
    {
        $model = match ($table) {
            'categories' => new Category,
            'groups' => new Group,
            'types' => new Type,
            'mapRegions' => new Region,
            'mapConstellations' => new Constellation,
            default => new System,
        };

        $timestamps = ['created_at' => now(), 'updated_at' => now()];

        DB::table($model->getTable())->upsert(
            array_map(fn (array $record): array => [...$record, ...$timestamps], $records),
            $model->getKeyName(),
        );
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function record(string $table, array $row): array
    {
        $name = $row['name']['en'] ?? '';
        $description = $row['description']['en'] ?? '';

        return match ($table) {
            'categories' => [
                'category_id' => $row['categoryID'],
                'name' => $name,
                'published' => $row['published'],
            ],
            'groups' => [
                'group_id' => $row['groupID'],
                'category_id' => $row['categoryID'],
                'name' => $name,
                'published' => $row['published'],
            ],
            'types' => [
                'type_id' => $row['typeID'],
                'group_id' => $row['groupID'],
                'name' => $name,
                'description' => $description,
                'published' => $row['published'],
            ],
            'mapRegions' => [
                'region_id' => $row['regionID'],
                'name' => $name,
                'description' => $description,
            ],
            'mapConstellations' => [
                'constellation_id' => $row['constellationID'],
                'region_id' => $row['regionID'],
                'name' => $name,
            ],
            default => [
                'system_id' => $row['solarSystemID'],
                'constellation_id' => $row['constellationID'],
                'name' => $name,
                'security_class' => $row['securityClass'] ?? null,
                'security_status' => $row['securityStatus'],
            ],
        };
    }
}
