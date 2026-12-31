<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Services\Sde;

use Seatplus\Eveapi\Models\Settings\GlobalSettings;

class SdeImportState
{
    private const string IMPORT = 'sde_import';

    private const string FAILURE = 'sde_import_failure';

    public function recordImport(SdeRelease $release): void
    {
        setting([self::IMPORT, [
            'release' => $release->name,
            'released_at' => $release->releasedAt,
            'imported_at' => now()->toIso8601String(),
            'versions' => $release->versions(),
        ]]);

        GlobalSettings::query()->where('name', self::FAILURE)->delete();
    }

    public function recordFailure(string $reason): void
    {
        setting([self::FAILURE, ['failed_at' => now()->toIso8601String(), 'reason' => $reason]]);
    }

    /** @return array{release: string, released_at: string, imported_at: string}|null */
    public function lastImport(): ?array
    {
        $import = setting(self::IMPORT);

        return $import === null ? null : [
            'release' => $import->release,
            'released_at' => $import->released_at,
            'imported_at' => $import->imported_at,
        ];
    }

    /** @return array{failed_at: string, reason: string}|null */
    public function lastFailure(): ?array
    {
        $failure = setting(self::FAILURE);

        return $failure === null ? null : ['failed_at' => $failure->failed_at, 'reason' => $failure->reason];
    }

    /** @return array<string, string> */
    public function importedVersions(): array
    {
        return (array) (setting(self::IMPORT)->versions ?? []);
    }
}
