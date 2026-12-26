<?php

namespace Seatplus\Eveapi\Services;

use Closure;
use Composer\InstalledVersions;

final class SeatplusVersion
{
    public static function current(): string
    {
        return self::resolve(
            fn (string $package): ?string => InstalledVersions::isInstalled($package) ? InstalledVersions::getPrettyVersion($package) : null
        );
    }

    /** @param Closure(string): ?string $installedVersion */
    public static function resolve(Closure $installedVersion): string
    {
        // Composer reports no version for a replaced package, so the monorepo has to ask for core.
        return $installedVersion('seatplus/eveapi') ?? $installedVersion('seatplus/core') ?? 'dev';
    }
}
