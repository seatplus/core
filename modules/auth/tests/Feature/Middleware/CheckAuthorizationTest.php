<?php

use Illuminate\Support\Facades\Route;
use Seatplus\Auth\Enums\AffiliationType;
use Seatplus\Auth\Enums\AuthPermission;
use Seatplus\Auth\Http\Middleware\CheckAuthorization;
use Seatplus\Auth\Models\Permissions\Affiliation;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Auth\Models\Permissions\Role;
use Seatplus\Eveapi\Models\Alliance\AllianceInfo;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Character\CharacterRole;
use Spatie\Permission\PermissionRegistrar;

use function Pest\Laravel\get;
use function Pest\Laravel\post;

describe('middleware checks permission and affiliation', function () {
    beforeEach(function () {
        $this->role = Role::query()->create(['name' => fake()->name]);
        $this->permission_name = fake()->name;
        $this->permission = Permission::create(['name' => $this->permission_name]);
        $this->role->givePermissionTo($this->permission);

        $this->test_user->assignRole($this->role);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        Route::middleware([CheckAuthorization::class.":$this->permission_name"])
            ->prefix('character')
            ->name('character.')
            ->group(function () {
                Route::post('/test/', fn () => response('Hello World'))->name('post');
                Route::get('/character/{character_id}/', fn (int $character_id) => response('Hello World'))->name('character');
                Route::get('/corporation/{corporation_id}/', fn (int $corporation_id) => response('Hello World'))->name('corporation');
                Route::get('/alliance/{alliance_id}/', fn (int $alliance_id) => response('Hello World'))->name('alliance');
                Route::get('/character_ids', fn () => response('Hello World'))->name('character_ids');
                Route::get('/corporation_ids', fn () => response('Hello World'))->name('corporation_ids');
                Route::get('/alliance_ids', fn () => response('Hello World'))->name('alliance_ids');
            });

        Route::middleware([CheckAuthorization::class.":$this->permission_name,Director"])
            ->prefix('corporation')
            ->name('corporation.')
            ->group(function () {
                Route::post('/test/', fn () => response('Hello World'))->name('post');
                Route::get('/character/{character_id}/', fn (int $character_id) => response('Hello World'))->name('character');
                Route::get('/corporation/{corporation_id}/', fn (int $corporation_id) => response('Hello World'))->name('corporation');
                Route::get('/alliance/{alliance_id}/', fn (int $alliance_id) => response('Hello World'))->name('alliance');
                Route::get('/character_ids', fn () => response('Hello World'))->name('character_ids');
                Route::get('/corporation_ids', fn () => response('Hello World'))->name('corporation_ids');
                Route::get('/alliance_ids', fn () => response('Hello World'))->name('alliance_ids');
            });

        $this->secondary_character = CharacterInfo::factory()->create();
    });

    it('returns forbidden when conflicting id parameters are provided', function () {
        assignPermissionToTestUser(['superuser']);

        $this->actingAs($this->test_user);

        post(route('character.post'), [
            'character_id' => $this->test_character->character_id,
            'corporation_id' => $this->test_character->corporation->corporation_id,
        ])->assertForbidden();
    });

    it('it validates parameters for superuser', function (string $method, string $route, int|array $route_param, string $status = 'ok') {
        assignPermissionToTestUser(['superuser']);

        $this->actingAs($this->test_user);

        $response = match ($method) {
            'post' => post(route($route, $route_param)),
            'get' => get(route($route, $route_param)),
            default => throw new InvalidArgumentException("Unsupported method [$method]"),
        };

        match ($status) {
            'forbidden' => $response->assertForbidden(), // 403
            'ok' => $response->assertOk(),
            default => throw new InvalidArgumentException("Unsupported status [$status]"),
        };
    })
        ->with([
            // Character
            ['post', 'character.post', fn () => ['character_id' => test()->test_character->character_id]],
            ['post', 'character.post', fn () => ['corporation_id' => test()->test_character->corporation->corporation_id]],
            ['post', 'character.post', fn () => ['alliance_id' => test()->test_character->alliance->alliance_id]],
            ['get', 'character.character', fn () => test()->test_character->character_id],
            ['get', 'character.corporation', fn () => test()->test_character->corporation->corporation_id],
            ['get', 'character.alliance', fn () => test()->test_character->alliance->alliance_id],
            //        ['get', 'character.character_ids', fn () => ['character_ids' => []], 'forbidden'],
            //        ['get', 'character.corporation_ids', fn () => ['corporation_ids' => []], 'forbidden'],
            //        ['get', 'character.alliance_ids', fn () => ['alliance_ids' => []], 'forbidden'],
            ['get', 'character.character_ids', fn () => ['character_ids' => [test()->test_character->character_id]]],
            ['get', 'character.corporation_ids', fn () => ['corporation_ids' => [test()->test_character->corporation->corporation_id]]],
            ['get', 'character.corporation_ids', fn () => ['alliance_ids' => [test()->test_character->alliance->alliance_id]]],
            // Corporation Role
            ['post', 'corporation.post', fn () => ['character_id' => test()->test_character->character_id]],
            ['post', 'corporation.post', fn () => ['corporation_id' => test()->test_character->corporation->corporation_id]],
            ['post', 'corporation.post', fn () => ['alliance_id' => test()->test_character->alliance->alliance_id]],
            ['get', 'corporation.character', fn () => test()->test_character->character_id],
            ['get', 'corporation.corporation', fn () => test()->test_character->corporation->corporation_id],
            ['get', 'corporation.alliance', fn () => test()->test_character->alliance->alliance_id],
            //        ['get', 'corporation.character_ids', fn () => ['corporation_ids' => []], 'forbidden'],
            //        ['get', 'corporation.corporation_ids', fn () => ['corporation_ids' => []], 'forbidden'],
            //        ['get', 'corporation.alliance_ids', fn () => ['alliance_ids' => []], 'forbidden'],
            ['get', 'corporation.character_ids', fn () => ['corporation_ids' => [test()->test_character->character_id]]],
            ['get', 'corporation.corporation_ids', fn () => ['corporation_ids' => [test()->test_character->corporation->corporation_id]]],
            ['get', 'corporation.alliance_ids', fn () => ['alliance_ids' => [test()->test_character->alliance->alliance_id]]],
        ]);

    it('checks owned character ids', function (string $method, string $route, array|int $route_param, string $status = 'ok') {
        expect($this->test_user->can('superuser'))->toBeFalse();

        // Ensure no stale character roles from other test runs pollute the permission check.
        // This test verifies that owning a character does NOT grant corporation-level access.
        CharacterRole::query()->delete();

        $this->actingAs($this->test_user);

        // Act
        $response = match ($method) {
            'post' => post(route($route, $route_param)),
            'get' => get(route($route, $route_param)),
            default => throw new InvalidArgumentException("Unsupported method [$method]"),
        };

        // Assert

        match ($status) {
            'forbidden' => $response->assertForbidden(), // 403
            'ok' => $response->assertOk(),
            default => throw new InvalidArgumentException("Unsupported status [$status]"),
        };
    })
        ->with([
            ['post', 'character.post', fn () => ['character_id' => test()->test_character->character_id]],
            ['post', 'character.post', fn () => ['corporation_id' => test()->test_character->corporation->corporation_id], 'forbidden'],
            ['post', 'character.post', fn () => ['alliance_id' => test()->test_character->alliance->alliance_id], 'forbidden'],
            ['get', 'character.character', fn () => test()->test_character->character_id],
            ['get', 'character.corporation', fn () => test()->test_character->corporation->corporation_id, 'forbidden'],
            ['get', 'character.alliance', fn () => test()->test_character->alliance->alliance_id, 'forbidden'],
            ['get', 'character.character_ids', fn () => ['character_ids' => [test()->test_character->character_id]]],
            ['get', 'character.corporation_ids', fn () => ['corporation_ids' => [test()->test_character->corporation->corporation_id]], 'forbidden'],
            ['get', 'character.corporation_ids', fn () => ['alliance_ids' => [test()->test_character->alliance->alliance_id]], 'forbidden'],
            // Corporation Role
            ['post', 'corporation.post', fn () => ['character_id' => test()->test_character->character_id]],
            ['post', 'corporation.post', fn () => ['corporation_id' => test()->test_character->corporation->corporation_id], 'forbidden'],
            ['post', 'corporation.post', fn () => ['alliance_id' => test()->test_character->alliance->alliance_id], 'forbidden'],
            ['get', 'corporation.character', fn () => test()->test_character->character_id],
            ['get', 'corporation.corporation', fn () => test()->test_character->corporation->corporation_id, 'forbidden'],
            ['get', 'corporation.alliance', fn () => test()->test_character->alliance->alliance_id, 'forbidden'],
            ['get', 'corporation.character_ids', fn () => ['corporation_ids' => [test()->test_character->character_id]]],
            ['get', 'corporation.corporation_ids', fn () => ['corporation_ids' => [test()->test_character->corporation->corporation_id]], 'forbidden'],
            ['get', 'corporation.alliance_ids', fn () => ['alliance_ids' => [test()->test_character->alliance->alliance_id]], 'forbidden'],
        ]);

    it('checks owned corporation id', function (string $method, string $route, array|int $route_param) {
        expect($this->test_user->can('superuser'))->toBeFalse();

        CharacterRole::query()->delete();

        CharacterRole::factory()->create([
            'character_id' => $this->test_character->character_id,
            'roles' => ['Director'],
        ]);

        $this->actingAs($this->test_user);

        match ($method) {
            'post' => post(route($route, $route_param))->assertOk(),
            'get' => get(route($route, $route_param))->assertOk(),
            default => throw new InvalidArgumentException("Unsupported method [$method]"),
        };
    })
        ->with([
            ['post', 'corporation.post', fn () => ['corporation_id' => test()->test_character->corporation->corporation_id]],
            ['get', 'corporation.corporation_ids', fn () => ['character_ids' => [test()->test_character->corporation->corporation_id]]],
            ['get', 'corporation.corporation', fn () => test()->test_character->corporation->corporation_id],
        ]);

    it('checks affiliated ids', function (string $method, string $route, array|int $route_param, string $status = 'ok') {
        expect($this->test_user->can('superuser'))->toBeFalse();

        createAffiliation(
            $this->role,
            $this->secondary_character->alliance->alliance_id,
            AllianceInfo::class,
            AffiliationType::ALLOWED
        );

        $this->actingAs($this->test_user);

        // Act
        $response = match ($method) {
            'post' => post(route($route), $route_param),
            'get' => get(route($route, $route_param)),
            default => throw new InvalidArgumentException("Unsupported method [$method]"),
        };

        // Assert
        // Spatie types the roles relation against its own contract, so pin the subclass.
        /** @var Role $assigned_role */
        $assigned_role = $this->test_user->roles->first();
        /** @var Permission $granted_permission */
        $granted_permission = $assigned_role->permissions->first();

        expect($this->test_user->roles)->toHaveCount(1)
            ->and($granted_permission->name)->toBe($this->permission_name);

        match ($status) {
            'forbidden' => $response->assertForbidden(), // 403
            'ok' => $response->assertOk(),
            default => throw new InvalidArgumentException("Unsupported status [$status]"),
        };
    })
        ->with([
            ['post', 'character.post', fn () => ['character_id' => test()->secondary_character->character_id]],
            ['post', 'character.post', fn () => ['corporation_id' => test()->secondary_character->corporation->corporation_id]],
            ['post', 'character.post', fn () => ['alliance_id' => test()->secondary_character->alliance->alliance_id]],
            ['get', 'character.character', fn () => test()->secondary_character->character_id],
            ['get', 'character.corporation', fn () => test()->secondary_character->corporation->corporation_id],
            ['get', 'character.alliance', fn () => test()->secondary_character->alliance->alliance_id],
            ['get', 'character.character_ids', fn () => ['character_ids' => [test()->secondary_character->character_id]]],
            ['get', 'character.corporation_ids', fn () => ['corporation_ids' => [test()->secondary_character->corporation->corporation_id]]],
            ['get', 'character.corporation_ids', fn () => ['alliance_ids' => [test()->secondary_character->alliance->alliance_id]]],
            // Corporation Role
            ['post', 'corporation.post', fn () => ['character_id' => test()->secondary_character->character_id]],
            ['post', 'corporation.post', fn () => ['corporation_id' => test()->secondary_character->corporation->corporation_id]],
            ['post', 'corporation.post', fn () => ['alliance_id' => test()->secondary_character->alliance->alliance_id]],
            ['get', 'corporation.character', fn () => test()->secondary_character->character_id],
            ['get', 'corporation.corporation', fn () => test()->secondary_character->corporation->corporation_id],
            ['get', 'corporation.alliance', fn () => test()->secondary_character->alliance->alliance_id],
            ['get', 'corporation.character_ids', fn () => ['corporation_ids' => [test()->secondary_character->character_id]]],
            ['get', 'corporation.corporation_ids', fn () => ['corporation_ids' => [test()->secondary_character->corporation->corporation_id]]],
            ['get', 'corporation.alliance_ids', fn () => ['alliance_ids' => [test()->secondary_character->alliance->alliance_id]]],
        ]);

    it('returns forbidden for non affiliated ids', function (string $method, string $route, array|int $route_param, string $status = 'ok') {
        expect($this->test_user->can('superuser'))->toBeFalse();

        createAffiliation(
            $this->role,
            $this->secondary_character->character_id,
            CharacterInfo::class,
            AffiliationType::FORBIDDEN
        );

        $this->actingAs($this->test_user);

        $response = match ($method) {
            'post' => post(route($route), $route_param),
            'get' => get(route($route, $route_param)),
            default => throw new InvalidArgumentException("Unsupported method [$method]"),
        };

        match ($status) {
            'forbidden' => $response->assertForbidden(), // 403
            'ok' => $response->assertOk(),
            default => throw new InvalidArgumentException("Unsupported status [$status]"),
        };
    })
        ->with([
            // POST
            ['post', 'character.post', fn () => ['character_id' => test()->secondary_character->character_id], 'forbidden'],
            ['post', 'character.post', fn () => ['character_id' => test()->test_character->character_id], 'ok'],
            ['post', 'character.post', fn () => ['character_ids' => [test()->secondary_character->character_id]], 'forbidden'],
            ['post', 'character.post', fn () => ['character_ids' => [test()->test_character->character_id]], 'ok'],
            ['post', 'character.post', fn () => ['character_ids' => [test()->test_character->character_id, test()->secondary_character->character_id]], 'forbidden'],
            // GET
            ['get', 'character.character', fn () => test()->secondary_character->character_id, 'forbidden'],
            ['get', 'character.character', fn () => test()->test_character->character_id, 'ok'],
            ['get', 'character.character_ids', fn () => ['character_ids' => [test()->secondary_character->character_id]], 'forbidden'],
            ['get', 'character.character_ids', fn () => ['character_ids' => [test()->test_character->character_id]], 'ok'],
            ['get', 'character.character_ids', fn () => ['character_ids' => [test()->test_character->character_id, test()->secondary_character->character_id]], 'forbidden'],
        ]);

    it('works with duplication of params', function () {
        expect($this->test_user->can('superuser'))->toBeFalse();

        $this->actingAs($this->test_user);

        get(route('character.character', [
            'character_id' => $this->test_character->character_id,
            '0' => $this->test_character->character_id,
        ]))->assertOk();
    });
});

describe('middleware checks permission or corporation role test', function () {
    beforeEach(function () {
        $this->role = Role::query()->create(['name' => fake()->name]);
        $this->permission_name = fake()->streetName();
        $this->permission = Permission::create(['name' => $this->permission_name]);

        Route::middleware([CheckAuthorization::class.":$this->permission_name,Accountant"])
            ->prefix('test')
            ->get('/', fn () => 'test')->name('test');
    });

    it('user has permission', function (string $permission) {
        $this->actingAs($this->test_user);
        assignPermissionToTestUser($permission);

        $response = $this->get(route('test'));
        $response->assertStatus(200);
    })->with([
        'superuser' => 'superuser',
        'accountant' => fn () => test()->permission_name,
    ]);

    it('has corporation_role', function (string $corporation_role) {
        $this->actingAs($this->test_user);
        CharacterRole::query()->delete();

        CharacterRole::factory()->create([
            'character_id' => $this->test_character->character_id,
            'roles' => [$corporation_role],
        ]);

        $response = $this->get(route('test'));
        $response->assertStatus(200);
    })->with([
        'Accountant' => 'Accountant',
        'Director' => 'Director',
    ]);

    it('is missing corporation_role', function () {
        $this->actingAs($this->test_user);
        CharacterRole::query()->delete();

        $response = $this->get(route('test'));
        $response->assertStatus(403);
    });
});

describe('ids and corporation roles do not replace the permission', function () {
    beforeEach(function () {
        Permission::findOrCreate('manage something');
        CharacterRole::query()->delete();

        Route::middleware([CheckAuthorization::class.':manage something'])->any('/manage', fn () => 'ok')->name('manage');

        $this->actingAs($this->test_user);
    });

    it('denies a user without the permission', function (array $input) {
        get(route('manage', $input))->assertForbidden();
        post(route('manage'), $input)->assertForbidden();
    })->with([
        'no ids' => fn () => [],
        'own character' => fn () => ['character_id' => test()->test_character->character_id],
        'own characters' => fn () => ['character_ids' => [test()->test_character->character_id]],
    ]);

    it('denies a director when the route names no corporation role', function (array $input) {
        CharacterRole::factory()->create([
            'character_id' => $this->test_character->character_id,
            'roles' => ['Director'],
        ]);

        get(route('manage', $input))->assertForbidden();
    })->with([
        'no ids' => fn () => [],
        'own character' => fn () => ['character_id' => test()->test_character->character_id],
        'own corporation' => fn () => ['corporation_id' => test()->test_character->corporation->corporation_id],
    ]);

    it('allows a user with the permission', function () {
        assignPermissionToTestUser('manage something');

        get(route('manage'))->assertOk();
        get(route('manage', ['character_id' => $this->test_character->character_id]))->assertOk();
    });

    it('does not let a director use the permission for the own corporation without affiliation', function () {
        assignPermissionToTestUser('manage something');
        CharacterRole::factory()->create([
            'character_id' => $this->test_character->character_id,
            'roles' => ['Director'],
        ]);

        get(route('manage', ['corporation_id' => $this->test_character->corporation->corporation_id]))->assertForbidden();
    });
});

function createAffiliation(Role $role, int|string $affiliatable_id, string $affiliatable_type, AffiliationType $type): Affiliation
{
    /** @var Affiliation $affiliation */
    $affiliation = Affiliation::query()->create([
        'role_id' => $role->id,
        'affiliatable_id' => $affiliatable_id,
        'affiliatable_type' => $affiliatable_type,
        'type' => $type->value,
    ]);

    return $affiliation;
}

it('builds the middleware string', function (array $arguments, string $parameters) {
    expect(CheckAuthorization::using(...$arguments))->toBe("Seatplus\Auth\Http\Middleware\CheckAuthorization:{$parameters}");
})->with([
    'enum' => [[AuthPermission::AdministrateAccessControlGroups], 'administrate access control groups'],
    'string' => [['view example plugin'], 'view example plugin'],
    'enum and role' => [[AuthPermission::Superuser, 'director'], 'superuser,director'],
    'string and roles' => [['wallet_journals', 'Accountant', 'Junior_Accountant'], 'wallet_journals,Accountant|Junior_Accountant'],
]);
