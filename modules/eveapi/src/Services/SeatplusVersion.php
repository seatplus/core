<?php

namespace Seatplus\Eveapi\Services;

use Closure;
use Composer\InstalledVersions;

final class SeatplusVersion
{
    public static function current(): string
    {
        return self::fromFile(InstalledVersions::getRootPackage()) ?? self::resolve(
            fn (string $package): ?string => InstalledVersions::isInstalled($package) ? InstalledVersions::getPrettyVersion($package) : null
        );
    }

    /** @param array{name: string, install_path: string, ...} $rootPackage */
    public static function fromFile(array $rootPackage): ?string
    {
        $file = "{$rootPackage['install_path']}/VERSION";

        // Any other application that installs the split package may have a VERSION file of its own.
        if ($rootPackage['name'] !== 'seatplus/core' || ! is_file($file)) {
            return null;
        }

        return trim((string) file_get_contents($file)) ?: null;
    }

    /** @param Closure(string): ?string $installedVersion */
    public static function resolve(Closure $installedVersion): string
    {
        // Composer reports no version for a replaced package, so the monorepo has to ask for core.
        return $installedVersion('seatplus/eveapi') ?? $installedVersion('seatplus/core') ?? 'dev';
    }
}
