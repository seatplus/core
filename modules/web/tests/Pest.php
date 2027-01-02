<?php

use Illuminate\Support\Facades\Event;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Auth\Models\Permissions\Role;
use Seatplus\Auth\Models\User;
use Seatplus\Eveapi\Models\Character\CharacterRole;
use Seatplus\Eveapi\Models\RefreshToken;
use Seatplus\Eveapi\Testing\TestDatabaseGuard;
use Seatplus\Web\Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "uses()" function to bind a different classes or traits.
|
*/

/** @link https://pestphp.com/docs/underlying-test-case */
uses(TestCase::class)->in(__DIR__.'/Feature', __DIR__.'/Unit');

// Found through the class, because the package lies in vendor when a module is installed alone.
require_once dirname((string) new ReflectionClass(TestDatabaseGuard::class)->getFileName()).'/helpers.php';

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

/** @link https://pestphp.com/docs/expectations#custom-expectations */

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function assignPermission(User $user, array|string $permission_strings): void
{
    $permission_strings = is_array($permission_strings) ? $permission_strings : [$permission_strings];

    foreach ($permission_strings as $string) {
        $user->givePermissionTo(Permission::findOrCreate($string));
    }
}

function updateRefreshTokenWithScopes(RefreshToken $refreshToken, array $scopes): RefreshToken
{
    $refreshToken->update(['scopes' => $scopes]);

    return $refreshToken;
}

/**
 * Create a role via HTTP, set its affiliations, optionally assign permissions, and add a member.
 *
 * Uses the ACL HTTP endpoints so tests exercise the real request/response cycle.
 * Permissions are still assigned directly — no HTTP endpoint exists for that.
 *
 * Both collaborators are passed in: a helper function has no $this, and Pest's test()
 * is typed as TestCall, so reaching the running case through it is unresolvable.
 *
 * @param  array<array{entity_id: int, entity_type: string, affiliation_type: string}>  $affiliations
 * @param  string[]  $permissions
 */
function createRoleViaHttp(
    TestCase $case,
    User $actor,
    string $roleName,
    array $affiliations,
    User $member,
    array $permissions = [],
    string $roleType = 'manual',
): Role {
    $case->actingAs($actor)
        ->followingRedirects()
        ->postJson(route('acl.store'), ['name' => $roleName, 'type' => $roleType]);

    // Queried rather than Role::findByName(), which is declared to return Spatie's
    // base model and drops the concrete seatplus Role this helper promises.
    $role = Role::query()->where('name', $roleName)->firstOrFail();

    if (! empty($affiliations)) {
        $case->actingAs($actor)
            ->postJson(route('acl.update.'.$roleType, $role->id), ['affiliated' => $affiliations])
            ->assertRedirect();
        $role->refresh();
    }

    foreach ($permissions as $permissionName) {
        $role->givePermissionTo(Permission::findOrCreate($permissionName));
    }

    $case->actingAs($actor)
        ->post(route('acl.member.add', [$role->id, $member->id]))
        ->assertRedirect();

    return $role->refresh();
}

/**
 * A user without in-game roles who holds each permission for one corporation only.
 *
 * @param  array<string, int>  $corporationIds  keyed by permission name
 */
function userWithPermissionsPerCorporation(TestCase $case, User $actor, array $corporationIds): User
{
    $user = Event::fakeFor(fn () => User::factory()->create());
    CharacterRole::query()
        ->whereIn('character_id', $user->characters->pluck('character_id'))
        ->update(['roles' => []]);

    foreach ($corporationIds as $permission => $corporationId) {
        createRoleViaHttp($case, $actor,
            roleName: $permission,
            affiliations: [['entity_id' => $corporationId, 'entity_type' => 'corporation', 'affiliation_type' => 'allowed']],
            member: $user,
            permissions: [$permission],
        );
    }

    cache()->flush();

    return $user->refresh();
}
