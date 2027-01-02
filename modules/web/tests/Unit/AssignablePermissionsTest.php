<?php

declare(strict_types=1);

use Seatplus\Auth\Enums\AuthPermission;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Eveapi\Enums\EveapiPermission;
use Seatplus\Web\Enums\WebPermission;
use Seatplus\Web\Services\Plugins\PluginRegistry;
use Seatplus\Web\Services\Plugins\SeatplusPlugin;
use Seatplus\Web\Support\AccessControl\AssignablePermissions;

const CORE_PERMISSION_GROUPS = [
    ['name' => 'Character', 'permissions' => ['assets', 'contracts', 'mails', 'skills']],
    ['name' => 'Character and corporation', 'permissions' => ['contacts', 'wallet_journals']],
    ['name' => 'Corporation', 'permissions' => ['members', 'view member tracking']],
    ['name' => 'Personnel', 'permissions' => [
        'view member compliance',
        'member compliance: review user',
        'can accept or deny applications',
        'can open or close corporations for recruitment',
    ]],
    ['name' => 'Administration', 'permissions' => [
        'administrate access control groups',
        'view access control',
        'manage manual locations',
        'queue.manager',
        'superuser',
    ]],
];

/** @param list<BackedEnum|string> $permissions */
function registerPluginWithPermissions(string $package, array $permissions): void
{
    resolve(PluginRegistry::class)->register(new class($package, $permissions) extends SeatplusPlugin
    {
        /** @param list<BackedEnum|string> $permissions */
        public function __construct(private readonly string $package, private readonly array $permissions) {}

        public function package(): string
        {
            return $this->package;
        }

        public function permissions(): array
        {
            return $this->permissions;
        }
    });
}

it('offers the permissions of all modules that grant something', function () {
    expect(AssignablePermissions::all()->all())->toBe([
        'administrate access control groups',
        'assets',
        'can accept or deny applications',
        'can open or close corporations for recruitment',
        'contacts',
        'contracts',
        'mails',
        'manage manual locations',
        'member compliance: review user',
        'members',
        'queue.manager',
        'skills',
        'superuser',
        'view access control',
        'view member compliance',
        'view member tracking',
        'wallet_journals',
    ]);
});

it('keeps offering a permission that exists in the database', function (string $permission) {
    Permission::findOrCreate($permission);

    expect(AssignablePermissions::all())->toContain($permission);
})->with(['plugin' => 'view example plugin', 'without effect' => 'corporation_history']);

it('groups the permissions of the core', function () {
    expect(AssignablePermissions::groups()->all())->toBe(CORE_PERMISSION_GROUPS);
});

it('has a group for every permission of the core that has an effect', function () {
    $cases = collect([...EveapiPermission::cases(), ...AuthPermission::cases(), ...WebPermission::cases()])
        ->reject(fn (BackedEnum $permission): bool => in_array($permission, AssignablePermissions::WITHOUT_EFFECT, true))
        ->map(fn (BackedEnum $permission): string => $permission->value)
        ->values();

    expect(AssignablePermissions::groups()->flatMap(fn (array $group): array => $group['permissions'])->all())
        ->toEqualCanonicalizing($cases->all());
});

it('translates the names of the core groups, but not those of plugins', function () {
    registerPluginWithPermissions('Language', ['view moons']);
    Permission::findOrCreate('left behind');
    app()->setLocale('de');

    expect(AssignablePermissions::groups()->pluck('name')->all())
        ->toBe(['Charakter', 'Charakter und Corporation', 'Corporation', 'Personal', 'Verwaltung', 'Language', 'Sonstiges']);
});

it('adds a group for every plugin with permissions', function () {
    registerPluginWithPermissions('acme/moon-mining', ['view moons', 'manage moons']);
    registerPluginWithPermissions('acme/minimal', []);
    registerPluginWithPermissions('acme/fleets', ['view fleets']);

    expect(AssignablePermissions::groups()->all())->toBe([
        ...CORE_PERMISSION_GROUPS,
        ['name' => 'acme/moon-mining', 'permissions' => ['view moons', 'manage moons']],
        ['name' => 'acme/fleets', 'permissions' => ['view fleets']],
    ]);
});

it('lists a permission only in the first group that has it', function () {
    registerPluginWithPermissions('acme/moon-mining', [EveapiPermission::Assets, 'view moons', 'view moons']);
    registerPluginWithPermissions('acme/fleets', ['view moons', 'superuser']);
    Permission::findOrCreate('assets');
    Permission::findOrCreate('view moons');

    expect(AssignablePermissions::groups()->all())->toBe([
        ...CORE_PERMISSION_GROUPS,
        ['name' => 'acme/moon-mining', 'permissions' => ['view moons']],
    ]);
});

it('lists permissions that exist only in the database under Other', function () {
    Permission::findOrCreate('view example plugin');
    Permission::findOrCreate('corporation_history');

    expect(AssignablePermissions::groups()->all())->toBe([
        ...CORE_PERMISSION_GROUPS,
        ['name' => 'Other', 'permissions' => ['corporation_history', 'view example plugin']],
    ]);
});

it('offers a permission without effect if a plugin declares it', function () {
    registerPluginWithPermissions('acme/history', [EveapiPermission::CorporationHistory]);

    expect(AssignablePermissions::groups()->last())->toBe(['name' => 'acme/history', 'permissions' => ['corporation_history']]);
});
