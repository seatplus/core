<?php

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Seatplus\Auth\Models\AccessControl\RoleMembership;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Auth\Models\Permissions\Role;
use Seatplus\Eveapi\Enums\EveapiPermission;
use Seatplus\Eveapi\Models\Character\CharacterRole;
use Seatplus\Web\Services\Sidebar\Sidebar;
use Seatplus\Web\Services\Sidebar\SidebarEntries;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

beforeEach(function () {
    Route::get('/moon-mining', fn () => 'moons')->name('moon-mining.index');
    Route::get('/moon-mining/taxes', fn () => 'taxes')->name('moon-mining.taxes');
    Route::get('/moon-mining/{moon}', fn () => 'moon')->name('moon-mining.show');
    Route::getRoutes()->refreshNameLookups();

    $this->actingAs($this->test_user);
});

/** @return Collection<int, string> */
function sidebarRoutes(string $category): Collection
{
    $entries = (new SidebarEntries)->getFilteredEntries()->firstWhere('name', $category)['entries'] ?? [];

    return collect($entries)->pluck('route')->values();
}

it('adds an entry behind the core entries of an existing category', function (string $category) {
    $before = sidebarRoutes('Character');

    resolve(Sidebar::class)->add(category: $category, name: 'Moons', route: 'moon-mining.index', icon: 'MoonIcon');

    expect($before)->not->toBeEmpty()
        ->and(sidebarRoutes('Character')->all())->toBe([...$before, 'moon-mining.index']);
})->with(['character', 'Character']);

it('lets two plugins add to the same new category', function () {
    resolve(Sidebar::class)->add(category: 'industry', name: 'Moons', route: 'moon-mining.index', icon: 'MoonIcon');
    resolve(Sidebar::class)->add(category: 'Industry', name: 'Taxes', route: 'moon-mining.taxes', icon: 'BanknotesIcon');

    $category = (new SidebarEntries)->getFilteredEntries()->last();

    expect($category['name'])->toBe('Industry')
        ->and($category['entries'])->toBe([
            ['name' => 'Moons', 'route' => 'moon-mining.index', 'icon' => 'MoonIcon', 'uri' => route('moon-mining.index')],
            ['name' => 'Taxes', 'route' => 'moon-mining.taxes', 'icon' => 'BanknotesIcon', 'uri' => route('moon-mining.taxes')],
        ]);
});

it('rejects a route that is already in the sidebar', function (string $route) {
    $sidebar = resolve(Sidebar::class);
    $sidebar->add(category: 'industry', name: 'Moons', route: 'moon-mining.index', icon: 'MoonIcon');

    $sidebar->add(category: 'other', name: 'Duplicate', route: $route, icon: 'MoonIcon');
})->with(['core' => 'home', 'plugin' => 'moon-mining.index'])->throws(InvalidArgumentException::class);

it('keeps the first entry and reports a duplicate in production', function () {
    Exceptions::fake();
    $this->app['env'] = 'production';

    resolve(Sidebar::class)->add(category: 'home', name: 'Evil', route: 'home', icon: 'MoonIcon');

    $home = (new SidebarEntries)->getFilteredEntries()->firstWhere('name', 'Home');

    expect($home['entries'])->toHaveCount(1)
        ->and($home['entries'][0]['name'])->toBe('Home');
    Exceptions::assertReported(InvalidArgumentException::class);
});

it('ignores the former config key', function () {
    config(['package.sidebar' => ['home' => []]]);

    expect(sidebarRoutes('Home')->all())->toBe(['home']);
});

it('resolves the route only when the sidebar is rendered', function () {
    resolve(Sidebar::class)->add(category: 'industry', name: 'Late', route: 'moon-mining.late', icon: 'MoonIcon');

    expect(fn () => (new SidebarEntries)->getFilteredEntries())->toThrow(RouteNotFoundException::class);

    Route::get('/moon-mining-late', fn () => 'late')->name('moon-mining.late');
    Route::getRoutes()->refreshNameLookups();

    expect(sidebarRoutes('Industry')->all())->toBe(['moon-mining.late']);
});

it('skips and reports an entry without a usable route in production', function (string $route) {
    Exceptions::fake();
    $this->app['env'] = 'production';

    $sidebar = resolve(Sidebar::class);
    $sidebar->add(category: 'industry', name: 'Broken', route: $route, icon: 'MoonIcon');
    $sidebar->add(category: 'industry', name: 'Moons', route: 'moon-mining.index', icon: 'MoonIcon');

    expect(sidebarRoutes('Industry')->all())->toBe(['moon-mining.index'])
        ->and(sidebarRoutes('Home')->all())->toBe(['home']);
    Exceptions::assertReportedCount(2);
})->with(['unknown' => 'moon-mining.unknown', 'missing parameter' => 'moon-mining.show']);

it('hides a plugin entry until the user has the permission', function () {
    resolve(Sidebar::class)->add(category: 'industry', name: 'Moons', route: 'moon-mining.index', icon: 'MoonIcon', permission: 'view moons');

    expect(sidebarRoutes('Industry'))->toBeEmpty();

    Permission::findOrCreate('view moons');
    $this->test_user->givePermissionTo('view moons');

    expect(sidebarRoutes('Industry')->all())->toBe(['moon-mining.index']);
});

it('stores the name of the permission, given as enum or as string', function (BackedEnum|string $permission) {
    $sidebar = resolve(Sidebar::class);
    $sidebar->add(category: 'industry', name: 'Moons', route: 'moon-mining.index', icon: 'MoonIcon', permission: $permission);

    expect($sidebar->categories()['industry'])->toBe([
        ['name' => 'Moons', 'route' => 'moon-mining.index', 'icon' => 'MoonIcon', 'permission' => 'wallet_journals'],
    ]);
})->with(['enum' => EveapiPermission::WalletJournals, 'string' => 'wallet_journals']);

it('shows a plugin entry to a character with the corporation role', function (?string $permission) {
    resolve(Sidebar::class)->add(category: 'industry', name: 'Moons', route: 'moon-mining.index', icon: 'MoonIcon', permission: $permission, characterRole: 'Accountant');

    expect(sidebarRoutes('Industry'))->toBeEmpty();

    CharacterRole::updateOrCreate(['character_id' => $this->test_character->character_id], ['roles' => ['Accountant']]);
    $this->test_user->unsetRelation('characters');

    expect(sidebarRoutes('Industry')->all())->toBe(['moon-mining.index']);
})->with(['with a permission' => 'view moons', 'without a permission' => null]);

it('shows a role moderator the control groups, but no plugin entry of the category', function () {
    $role = Role::create(['name' => 'moderated']);
    RoleMembership::query()->create([
        'role_id' => $role->id,
        'entity_type' => $this->test_user::class,
        'entity_id' => $this->test_user->id,
        'can_moderate' => true,
        'status' => 'active',
    ]);

    resolve(Sidebar::class)->add(category: 'Access Control', name: 'Audit', route: 'moon-mining.index', icon: 'MoonIcon', permission: 'view audit');

    expect(sidebarRoutes('Access Control')->all())->toBe(['acl.hub']);
});
