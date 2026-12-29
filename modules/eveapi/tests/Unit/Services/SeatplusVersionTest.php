<?php

use Composer\InstalledVersions;
use Illuminate\Support\Facades\File;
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

it('prefers the VERSION file of the image', function (string $package, ?string $content, ?string $expected) {
    $directory = sys_get_temp_dir().'/seatplus-version-'.bin2hex(random_bytes(6));
    mkdir($directory);

    if ($content !== null) {
        file_put_contents("{$directory}/VERSION", $content);
    }

    try {
        expect(SeatplusVersion::fromFile(['name' => $package, 'install_path' => $directory]))->toBe($expected);
    } finally {
        array_map(File::delete(...), glob("{$directory}/*"));
        rmdir($directory);
    }
})->with([
    'image' => ['seatplus/core', "5.2.0\n", '5.2.0'],
    'empty file' => ['seatplus/core', "\n", null],
    'no file' => ['seatplus/core', null, null],
    'file of another application' => ['acme/app', "1.0.0\n", null],
]);
