<?php

namespace App\Upgrade;

use App\Exceptions\UpgradeRefused;
use Illuminate\Contracts\Foundation\Application;

class UpgradePolicy
{
    public function __construct(private readonly Application $app) {}

    /** @throws UpgradeRefused */
    public function check(ReleaseVersion $installed, ReleaseVersion $image, ?string $preUpgradedTo): void
    {
        if ($installed->isRelease !== $image->isRelease && $this->app->environment('production')) {
            throw new UpgradeRefused("{$installed->name} and {$image->name} cannot be compared. Use a separate installation for nightlies.");
        }

        if (! $installed->isRelease || ! $image->isRelease) {
            return;
        }

        if ($image->isOlderThan($installed)) {
            throw new UpgradeRefused("The database is on {$installed->name} and cannot be downgraded to {$image->name}. Use the image {$installed->name} or newer, or restore a backup.");
        }

        $nextMajor = $installed->major() + 1;

        if ($image->major() > $nextMajor) {
            throw new UpgradeRefused("Upgrading from {$installed->name} to {$image->name} skips a major version. Upgrade to the last {$nextMajor}.x release first.");
        }

        $minimum = config()->string('upgrade.min_upgrade_from');

        if ($installed->isOlderThan(ReleaseVersion::parse($minimum))) {
            throw new UpgradeRefused("{$image->name} needs a database on at least {$minimum}, but this one is on {$installed->name}. Upgrade to {$minimum} first.");
        }

        $this->checkPreUpgrade($installed, $image, $preUpgradedTo);
    }

    private function checkPreUpgrade(ReleaseVersion $installed, ReleaseVersion $image, ?string $preUpgradedTo): void
    {
        $required = config('upgrade.requires_pre_upgrade');

        if (! is_string($required)) {
            return;
        }

        $required = ReleaseVersion::parse($required);

        if (! $installed->isOlderThan($required)) {
            return;
        }

        if ($preUpgradedTo !== null && ! ReleaseVersion::parse($preUpgradedTo)->isOlderThan($required)) {
            return;
        }

        throw new UpgradeRefused("{$image->name} needs a step that only the installed release can do. Run `php artisan seatplus:pre-upgrade --target={$image->name}` with the image {$installed->name} first.");
    }
}
