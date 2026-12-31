<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Services\Sde;

final readonly class SdeRelease
{
    /** @param array<string, array{version: string, url: string}> $tables */
    public function __construct(
        public string $name,
        public string $releasedAt,
        public array $tables,
    ) {}

    /** @return array<string, string> */
    public function versions(): array
    {
        return array_map(fn (array $table): string => $table['version'], $this->tables);
    }

    /**
     * @param  array<string, string>  $importedVersions
     * @return array<string, array{version: string, url: string}>
     */
    public function tablesChangedSince(array $importedVersions): array
    {
        return array_intersect_key($this->tables, array_diff_assoc($this->versions(), $importedVersions));
    }
}
