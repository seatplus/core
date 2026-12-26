<?php

use App\Upgrade\ReleaseVersion;

it('orders releases', function (string $older, string $newer) {
    expect(ReleaseVersion::parse($older)->isOlderThan(ReleaseVersion::parse($newer)))->toBeTrue()
        ->and(ReleaseVersion::parse($newer)->isOlderThan(ReleaseVersion::parse($older)))->toBeFalse();
})->with([
    ['5.2.0-alpha.1', '5.2.0-beta.1'],
    ['5.2.0-beta.3', '5.2.0-rc.1'],
    ['5.2.0-rc.2', '5.2.0-rc.10'],
    ['5.2.0-rc.1', '5.2.0'],
    ['5.2.0', '5.2.1-rc.1'],
    ['5.9.0', '5.10.0'],
    ['5.10.0', '6.0.0-rc.1'],
]);

it('treats a leading v as the same version', function () {
    expect(ReleaseVersion::parse('v5.2.0')->name)->toBe('5.2.0');
});

it('knows which builds are untagged', function (string $version, bool $isRelease) {
    expect(ReleaseVersion::parse($version)->isRelease)->toBe($isRelease);
})->with([
    ['5.2.0', true],
    ['v5.2.0-rc.1', true],
    ['dev-main', false],
    ['dev-6cafd7f85c0dee00e8f24a08df3d759dfa4e95d6', false],
    ['5.2.x-dev', false],
    ['1.0.0+no-version-set', false],
    ['dev', false],
]);
