<?php

use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Auth\Models\Permissions\Role;
use Seatplus\Web\Services\Plugins\PluginRegistry;
use Seatplus\Web\Services\Plugins\SeatplusPlugin;
use Seatplus\Web\Services\Sidebar\Sidebar;
use Seatplus\Web\Services\Sidebar\SidebarEntries;
use Seatplus\Web\Support\AccessControl\AssignablePermissions;

enum MoonPermission: string
{
    case ViewMoons = 'view moons';
}

interface MoonProvider {}

class MinimalPlugin extends SeatplusPlugin
{
    public function package(): string
    {
        return 'acme/minimal';
    }
}

class MoonPlugin extends SeatplusPlugin implements MoonProvider
{
    public function package(): string
    {
        return 'acme/moon-mining';
    }

    public function permissions(): array
    {
        return [MoonPermission::ViewMoons, 'manage moons'];
    }

    public function sidebar(Sidebar $sidebar): void
    {
        $sidebar->add(category: 'industry', name: 'Moons', route: 'moon-mining.index', icon: 'MoonIcon', permission: MoonPermission::ViewMoons);
    }
}

beforeEach(function () {
    Queue::fake();
    Route::get('/moon-mining', fn () => 'moons')->name('moon-mining.index');
    Route::getRoutes()->refreshNameLookups();
});

it('offers the permissions of a plugin, given as enum or as string', function () {
    $before = AssignablePermissions::all();

    resolve(PluginRegistry::class)->register(new MoonPlugin);

    expect(AssignablePermissions::all()->all())->toBe($before->push('view moons', 'manage moons')->sort()->values()->all())
        ->and(Permission::query()->whereIn('name', ['view moons', 'manage moons'])->exists())->toBeFalse();
});

it('adds the sidebar entry of a plugin', function () {
    resolve(PluginRegistry::class)->register(new MoonPlugin);

    expect(resolve(Sidebar::class)->categories()['industry'])->toBe([
        ['name' => 'Moons', 'route' => 'moon-mining.index', 'icon' => 'MoonIcon', 'permission' => 'view moons'],
    ]);
});

it('accepts a plugin that only names its package', function () {
    $permissions = AssignablePermissions::all()->all();
    $categories = resolve(Sidebar::class)->categories();

    resolve(PluginRegistry::class)->register($plugin = new MinimalPlugin);

    expect(resolve(PluginRegistry::class)->all()->all())->toBe([$plugin])
        ->and(AssignablePermissions::all()->all())->toBe($permissions)
        ->and(resolve(Sidebar::class)->categories())->toBe($categories);
});

it('finds a plugin by its interface', function () {
    resolve(PluginRegistry::class)->register(new MinimalPlugin);
    resolve(PluginRegistry::class)->register($plugin = new MoonPlugin);

    expect(resolve(PluginRegistry::class)->all()->whereInstanceOf(MoonProvider::class)->values()->all())->toBe([$plugin]);
});

it('grants a plugin permission that is not in the database yet', function (string $permission) {
    resolve(PluginRegistry::class)->register(new MoonPlugin);
    assignPermission($this->test_user, 'administrate access control groups');

    expect(Permission::query()->where('name', $permission)->exists())->toBeFalse()
        ->and($this->test_user->can($permission))->toBeFalse();

    $this->actingAs($this->test_user)
        ->post(route('acl.store'), ['name' => 'Miners', 'type' => 'manual', 'permissions' => [$permission]])
        ->assertValid()
        ->assertRedirect();

    $role = Role::query()->where('name', 'Miners')->firstOrFail();
    $this->test_user->assignRole($role);

    expect($role->permissions->pluck('name')->all())->toBe([$permission])
        ->and($this->test_user->refresh()->can($permission))->toBeTrue();
})->with(['enum' => 'view moons', 'string' => 'manage moons']);

it('shows the sidebar entry once the permission is granted', function () {
    resolve(PluginRegistry::class)->register(new MoonPlugin);
    $this->actingAs($this->test_user);

    expect((new SidebarEntries)->getFilteredEntries()->firstWhere('name', 'Industry'))->toBeNull();

    assignPermission($this->test_user, 'view moons');

    expect((new SidebarEntries)->getFilteredEntries()->firstWhere('name', 'Industry')['entries'])->toHaveCount(1);
});

it('rejects a permission that no plugin registers', function () {
    assignPermission($this->test_user, 'administrate access control groups');

    $this->actingAs($this->test_user)
        ->post(route('acl.store'), ['name' => 'Miners', 'type' => 'manual', 'permissions' => ['view moons']])
        ->assertInvalid(['permissions.0']);
});
