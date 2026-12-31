<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Services\Sde;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class SdeClient
{
    public const array TABLES = ['categories', 'groups', 'types', 'mapRegions', 'mapConstellations', 'mapSolarSystems'];

    private const string LATEST_RELEASE_URL = 'https://sde.evetech.net/tranquility/latest/';

    public function latestRelease(): SdeRelease
    {
        $manifest = Http::connectTimeout(5)->timeout(10)->get(self::LATEST_RELEASE_URL)->throw();
        $tables = [];

        foreach (self::TABLES as $table) {
            $version = $manifest->json("tables.{$table}.version");
            $url = $manifest->json("tables.{$table}.jsonl.url");

            if (! is_string($version) || ! is_string($url)) {
                throw new RuntimeException("The static data release does not contain the table {$table}.");
            }

            $tables[$table] = ['version' => $version, 'url' => $url];
        }

        return new SdeRelease((string) $manifest->json('release'), (string) $manifest->json('releaseDate'), $tables);
    }

    /** Keeps the file compressed, because /tmp of the containers lies in memory. */
    public function download(string $url, string $destination): void
    {
        Http::timeout(300)
            ->withHeaders(['Accept-Encoding' => 'gzip'])
            ->withOptions(['decode_content' => false])
            ->sink($destination)
            ->get($url)
            ->throw();
    }
}
