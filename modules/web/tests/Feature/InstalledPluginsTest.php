<?php

use Composer\InstalledVersions;
use Illuminate\Support\Facades\File;
use Seatplus\Web\Services\Plugins\InstalledPlugins;
use Seatplus\Web\Services\Plugins\Plugin;
use Seatplus\Web\Services\Plugins\PluginRegistry;
use Seatplus\Web\Services\Plugins\SeatplusPlugin;
use Seatplus\Web\Support\AccessControl\AssignablePermissions;

beforeEach(function () {
    $this->packages = storage_path('framework/testing/plugins');
    File::deleteDirectory($this->packages);
});

afterEach(function () {
    File::deleteDirectory($this->packages);
    InstalledVersions::reload(require dirname((string) new ReflectionClass(InstalledVersions::class)->getFileName()).'/installed.php');
});

/** @param array<string, string> $packages composer.json contents by package name */
function installPackages(string $directory, array $packages, string $type = 'seatplus-plugin'): void
{
    $versions = [];

    foreach ($packages as $name => $composerJson) {
        File::ensureDirectoryExists("{$directory}/{$name}/resources/js/Pages");
        File::put("{$directory}/{$name}/composer.json", $composerJson);
        File::put("{$directory}/{$name}/resources/js/Pages/Index.vue", '');
        File::put("{$directory}/{$name}/resources/js/Secret.vue", '');

        $versions[$name] = [
            'pretty_version' => '1.2.0', 'version' => '1.2.0.0', 'reference' => null, 'type' => $type,
            'install_path' => "{$directory}/{$name}", 'aliases' => [], 'dev_requirement' => false,
        ];
    }

    InstalledVersions::reload([
        'root' => ['name' => 'app', 'pretty_version' => '1.0.0', 'version' => '1.0.0.0', 'reference' => null, 'type' => 'project', 'install_path' => $directory, 'aliases' => [], 'dev' => true],
        'versions' => $versions,
    ]);
}

it('reads name, version and metadata of a plugin', function () {
    installPackages($this->packages, ['acme/moon-mining' => json_encode(['extra' => ['seatplus' => [
        'display-name' => 'Moon Mining',
        'docs' => 'https://example.com/docs',
        'uninstall-command' => 'moon-mining:uninstall',
    ]]])]);

    expect(InstalledPlugins::all()->all())->toEqual([
        new Plugin('acme/moon-mining', '1.2.0', 'Moon Mining', 'https://example.com/docs', 'moon-mining:uninstall'),
    ]);
});

it('tolerates missing and malformed metadata', function (string $composerJson) {
    installPackages($this->packages, ['acme/moon-mining' => $composerJson]);

    expect(InstalledPlugins::all()->all())->toEqual([
        new Plugin('acme/moon-mining', '1.2.0', 'acme/moon-mining', null, null),
    ]);
})->with([
    'no extra' => '{}',
    'no keys' => '{"extra": {"seatplus": {}}}',
    'wrong types' => '{"extra": {"seatplus": {"display-name": 1, "docs": [], "uninstall-command": false}}}',
    'no object' => '{"extra": {"seatplus": "yes"}}',
    'invalid JSON' => '{',
]);

it('names the permission group of a plugin after its display name', function () {
    installPackages($this->packages, ['acme/moon-mining' => '{"extra": {"seatplus": {"display-name": "Moon Mining"}}}']);

    resolve(PluginRegistry::class)->register(new class extends SeatplusPlugin
    {
        public function package(): string
        {
            return 'acme/moon-mining';
        }

        public function permissions(): array
        {
            return ['view moons'];
        }
    });

    expect(AssignablePermissions::groups()->last())->toBe(['name' => 'Moon Mining', 'permissions' => ['view moons']]);
});

it('ignores packages of another type', function () {
    installPackages($this->packages, ['acme/library' => '{}'], 'library');

    expect(InstalledPlugins::all())->toBeEmpty();
});

it('lists the plugins in the about command', function () {
    $composerJson = '{"extra": {"seatplus": {"display-name": "Moon Mining"}}}';
    installPackages($this->packages, ['acme/moon-mining' => $composerJson, 'other/moon-mining' => $composerJson]);

    $this->artisan('about', ['--only' => 'seatplus_plugins'])
        ->expectsOutputToContain('acme/moon-mining')
        ->expectsOutputToContain('other/moon-mining')
        ->assertSuccessful();
});

it('says in the about command that no plugin is installed', function () {
    $this->artisan('about', ['--only' => 'seatplus_plugins'])
        ->expectsOutputToContain('none')
        ->assertSuccessful();
});

it('finds the pages of a plugin for assertInertia', function () {
    installPackages($this->packages, ['acme/moon-mining' => '{}']);

    expect(resolve('inertia.view-finder')->find('acme/moon-mining::Index'))
        ->toBe(realpath("{$this->packages}/acme/moon-mining/resources/js/Pages").'/Index.vue');
});

it('does not find files outside the Pages directory of a plugin', function (string $page) {
    installPackages($this->packages, ['acme/moon-mining' => '{}']);

    resolve('inertia.view-finder')->find($page);
})->with([
    'parent directory' => 'acme/moon-mining::../Secret',
    'absolute path' => fn () => "acme/moon-mining::{$this->packages}/acme/moon-mining/resources/js/Secret",
    'package that is not installed' => 'acme/unknown::Index',
])->throws(InvalidArgumentException::class);
