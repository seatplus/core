<?php

use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Seatplus\Auth\Http\Middleware\CheckAuthorization;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Eveapi\Models\Character\CharacterRole;
use Seatplus\Eveapi\Models\Corporation\CorporationDivision;
use Seatplus\Web\Services\Sidebar\Sidebar;
use Seatplus\Web\Services\Sidebar\SidebarEntries;

beforeEach(function () {
    $this->test_character->roles()->update(['roles' => ['']]);
});

test('rendering the sidebar does not build the heavy user_permissions cache', function () {
    $this->actingAs($this->test_user);

    (new SidebarEntries)->getFilteredEntries();

    // the sidebar now checks permissions/corp-roles directly, without CanUserService::getUserPermissionObject()
    expect(cache()->has('user_permissions_'.$this->test_user->id))->toBeFalse();
});

test('user without superuser does not see access control', function () {
    $this->actingAs($this->test_user);

    $sidebar = (new SidebarEntries)->getFilteredEntries();

    expect($sidebar->pluck('name')->contains('Access Control'))->toBeFalse();
});

test('user with superuser does see access control', function () {
    $this->actingAs($this->test_user);

    $this->test_user->givePermissionTo('superuser');

    $sidebar = (new SidebarEntries)->getFilteredEntries();

    expect($sidebar->pluck('name')->contains('Access Control'))->toBeTrue();
});

test('user with view access control does see access control', function () {
    $this->actingAs($this->test_user);

    Permission::create(['name' => 'view access control']);

    $this->test_user->givePermissionTo('view access control');

    $sidebar = (new SidebarEntries)->getFilteredEntries();

    expect($sidebar->pluck('name')->contains('Access Control'))->toBeTrue();
});

test('user without view access control does see access control', function () {
    $this->actingAs($this->test_user);

    Permission::create(['name' => 'view access control']);

    $sidebar = (new SidebarEntries)->getFilteredEntries();

    expect($this->test_user->can('view access control'))->toBeFalse()
        ->and($sidebar->pluck('name')->contains('Access Control'))->toBeFalse();
});

test('either permission of the control groups entry shows it', function (string $permission) {
    $this->actingAs($this->test_user);

    expect(sidebarHasRoute('acl.hub'))->toBeFalse();

    assignPermission($this->test_user, $permission);

    expect(sidebarHasRoute('acl.hub'))->toBeTrue()
        ->and(resolve(Sidebar::class)->categories()['Access Control'][0]['permission'])
        ->toBe('view access control|administrate access control groups');
})->with(['view access control', 'administrate access control groups']);

test('user with director role can see membertracking', function () {
    $this->actingAs($this->test_user);

    $character_role = $this->test_character->roles;
    $character_role->roles = ['Director'];
    $character_role->save();

    expect($character_role->hasRole('roles', 'Director'))->toBeTrue();

    $sidebar = (new SidebarEntries)->getFilteredEntries();

    expect($sidebar->pluck('name')->contains('Corporation'))->toBeTrue();
});

test('user with accountant role can see corporation wallet', function () {
    $this->actingAs($this->test_user);

    // First check that wallets are not visible
    $sidebar = (new SidebarEntries)->getFilteredEntries();

    $corporation = $sidebar->firstWhere('name', 'Corporation');
    expect($corporation)->toBeNull();

    // Now give user necessary role
    CharacterRole::updateOrCreate([
        'character_id' => $this->test_character->character_id,
    ], [
        'roles' => ['Accountant'],
    ]);

    expect($this->test_character->refresh()->roles->hasRole('roles', 'Accountant'))->toBeTrue()
        ->and($this->test_character->roles->hasRole('roles', 'Director'))->toBeFalse();

    cache()->flush();
    $sidebar = (new SidebarEntries)->getFilteredEntries();

    $corporation = $sidebar->firstWhere('name', 'Corporation');
    expect($corporation)->not()->toBeNull();

    $entries = data_get($corporation, 'entries');
    expect(collect($entries)->firstWhere('name', 'Wallets'))->not()->toBeNull();
});

test('user with director role can see corporation wallet', function () {
    $this->actingAs($this->test_user);

    // First check that wallets are not visible
    $sidebar = (new SidebarEntries)->getFilteredEntries();

    expect($this->test_character->refresh()->roles->hasRole('roles', 'Director'))->toBeFalse();

    $corporation = $sidebar->firstWhere('name', 'Corporation');
    expect($corporation)->toBeNull();

    // Now give user necessary role
    CharacterRole::updateOrCreate([
        'character_id' => $this->test_character->character_id,
    ], [
        'roles' => ['Director'],
    ]);

    cache()->flush();

    // Re-read into a variable: expecting the identical expression to be false above
    // narrows it to false for PHPStan, which the write does not invalidate.
    $roles = $this->test_character->refresh()->roles;

    expect($roles->hasRole('roles', 'Director'))->toBeTrue();

    $sidebar = (new SidebarEntries)->getFilteredEntries();

    $corporation = $sidebar->firstWhere('name', 'Corporation');
    expect($corporation)->not()->toBeNull();

    $entries = data_get($corporation, 'entries');
    expect(collect($entries)->firstWhere('name', 'Wallets'))->not()->toBeNull();
});

test('an in-game role alone opens the corporation wallet entry and page', function (string $role) {
    CharacterRole::query()
        ->where('character_id', $this->test_character->character_id)
        ->update(['roles' => [$role]]);

    CorporationDivision::query()->create([
        'corporation_id' => $this->test_character->corporation_id,
        'division_type' => 'wallet',
        'division_id' => 1,
        'name' => 'Master Wallet',
    ]);

    $this->actingAs($this->test_user->refresh());

    expect($this->test_user->getAllPermissions())->toBeEmpty()
        ->and(sidebarHasRoute('corporation.wallet'))->toBeTrue();

    $this->get(route('corporation.wallet'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('corporationDivisions.0.corporation_id', $this->test_character->corporation_id));
})->with(['Accountant', 'Junior_Accountant', 'Director']);

test('the permission of the corporation wallet page shows its entry', function () {
    $this->actingAs($this->test_user);

    expect(sidebarHasRoute('corporation.wallet'))->toBeFalse();

    assignPermission($this->test_user, 'wallet_journals');

    expect(sidebarHasRoute('corporation.wallet'))->toBeTrue();
    $this->get(route('corporation.wallet'))->assertOk();
});

test('every entry asks for the same permission and role as its route', function () {
    // acl.hub is authorized in its controller, see RoleHubIndexControllerTest
    $entries = collect(resolve(Sidebar::class)->categories())->flatten(1)->reject(fn (array $entry) => $entry['route'] === 'acl.hub');

    $asked = $entries->mapWithKeys(fn (array $entry) => [
        $entry['route'] => implode(',', array_filter([$entry['permission'] ?? null, $entry['character_role'] ?? null])),
    ]);
    $required = $entries->mapWithKeys(fn (array $entry) => [
        $entry['route'] => collect(Route::getRoutes()->getByName($entry['route'])?->gatherMiddleware())
            ->filter(fn (mixed $middleware) => is_string($middleware) && str_starts_with($middleware, CheckAuthorization::class.':'))
            ->map(fn (string $middleware) => str($middleware)->after(':')->toString())
            ->implode(' and '),
    ]);

    expect($asked->filter())->not->toBeEmpty()
        ->and($asked->all())->toBe($required->all());
});

function sidebarHasRoute(string $route): bool
{
    return (new SidebarEntries)->getFilteredEntries()->pluck('entries')->flatten(1)->contains('route', $route);
}
