<?php

use Composer\InstalledVersions;
use Seatplus\Eveapi\Services\SeatplusVersion;

it('resolves the version', function (array $installed, string $expected) {
    expect(SeatplusVersion::resolve(fn (string $package): ?string => $installed[$package] ?? null))->toBe($expected);
})->with([
    'split package' => [['seatplus/eveapi' => '5.2.1'], '5.2.1'],
    'monorepo, where core replaces eveapi' => [['seatplus/eveapi' => null, 'seatplus/core' => '5.2.0'], '5.2.0'],
    'detached checkout, as in CI' => [['seatplus/core' => 'dev-dcd51a63792dda53c23acd7852315b6fefb3aca9'], 'dev-dcd51a63792dda53c23acd7852315b6fefb3aca9'],
    'neither installed' => [[], 'dev'],
]);

it('reads the version Composer installed', function () {
    $package = InstalledVersions::isInstalled('seatplus/core') ? 'seatplus/core' : 'seatplus/eveapi';

    expect(SeatplusVersion::current())->toBe(InstalledVersions::getPrettyVersion($package));
});
