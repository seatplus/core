<?php

namespace Seatplus\Web\Services\Plugins;

use Composer\InstalledVersions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;

class InstalledPlugins
{
    private const string PACKAGE_TYPE = 'seatplus-plugin';

    /** @return Collection<int, Plugin> */
    public static function all(): Collection
    {
        return collect(InstalledVersions::getInstalledPackagesByType(self::PACKAGE_TYPE))
            ->unique()
            ->sort()
            ->values()
            ->map(self::read(...));
    }

    private static function read(string $name): Plugin
    {
        $metadata = self::metadata($name);

        return new Plugin(
            name: $name,
            version: InstalledVersions::getPrettyVersion($name),
            displayName: $metadata['display-name'] ?? $name,
            docs: $metadata['docs'] ?? null,
            uninstallCommand: $metadata['uninstall-command'] ?? null,
        );
    }

    /** @return array<string, string> */
    private static function metadata(string $name): array
    {
        // Composer's runtime API does not expose the "extra" section.
        $path = InstalledVersions::getInstallPath($name).'/composer.json';
        $composer = File::exists($path) ? json_decode(File::get($path), true) : null;
        $metadata = data_get($composer, 'extra.seatplus');

        return is_array($metadata) ? array_filter($metadata, is_string(...)) : [];
    }
}
