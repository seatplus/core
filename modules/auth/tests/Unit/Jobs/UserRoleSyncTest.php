<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Seatplus\Auth\Enums\RoleMembershipStatus;
use Seatplus\Auth\Enums\RoleType;
use Seatplus\Auth\Jobs\RoleMemberSync;
use Seatplus\Auth\Jobs\UserRoleSync;
use Seatplus\Auth\Models\AccessControl\RoleMembership;
use Seatplus\Auth\Models\Permissions\Role;
use Seatplus\Auth\Models\User;
use Seatplus\Auth\Services\Permissions\CanUserService;
use Seatplus\Auth\Services\Roles\AbstractRoleService;
use Seatplus\Eveapi\Models\Character\CharacterAffiliation;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;
use Seatplus\Eveapi\Models\RefreshToken;
use Seatplus\Eveapi\Models\SsoScopes;

const REQUIRED_SCOPE = 'esi-mail.read_mail.v1';

function roleOfType(RoleType $type, ?int $corporation_id = null): Role
{
    $role = Role::query()->create(['name' => faker()->unique()->uuid(), 'type' => $type]);

    if ($corporation_id !== null) {
        RoleMembership::create(['role_id' => $role->id, 'entity_type' => CorporationInfo::class, 'entity_id' => $corporation_id]);
    }

    return $role;
}

function requireScopeFromEveryone(): void
{
    SsoScopes::factory()->create(['selected_scopes' => [REQUIRED_SCOPE], 'type' => 'global']);
}

function userOf(int $corporation_id, bool $is_compliant): User
{
    return Event::fakeFor(function () use ($corporation_id, $is_compliant): User {
        $user = User::factory()->create();
        $character_id = $user->characterUsers()->sole()->character_id;
        CharacterAffiliation::whereKey($character_id)->update(['corporation_id' => $corporation_id]);
        RefreshToken::find($character_id)->update(['scopes' => $is_compliant ? [REQUIRED_SCOPE] : []]);

        return $user;
    });
}

/** @return array<int, array{memberships: array<int, array<string, mixed>>, has_role: bool, is_cached: bool}> */
function roleStates(Role $role): array
{
    $memberships = RoleMembership::query()
        ->where(['role_id' => $role->id, 'entity_type' => User::class])
        ->get(['entity_id', 'can_moderate', 'status'])
        ->groupBy('entity_id');

    return User::query()->with('roles')->get()->mapWithKeys(fn (User $user): array => [$user->id => [
        'memberships' => $memberships->get($user->id)?->toArray() ?? [],
        'has_role' => $user->roles->contains($role),
        'is_cached' => Cache::has(CanUserService::userPermissionCacheKey($user->id)),
    ]])->all();
}

it('gives a user the same result as the full sync and leaves the others alone', function (RoleType $type, ?int $criterion) {
    requireScopeFromEveryone();
    $corporation_id = $this->test_character->corporation_id;
    $role = roleOfType($type, $criterion ?? $corporation_id);
    $memberships = [
        'none' => null,
        'active' => ['status' => RoleMembershipStatus::ACTIVE],
        'inactive' => ['status' => RoleMembershipStatus::INACTIVE],
        'pending' => ['status' => RoleMembershipStatus::PENDING],
        'moderator' => ['can_moderate' => true],
        'moderating member' => ['can_moderate' => true, 'status' => RoleMembershipStatus::ACTIVE],
    ];

    foreach ([$corporation_id, $corporation_id + 1] as $user_corporation_id) {
        foreach ([true, false] as $is_compliant) {
            foreach ($memberships as $membership) {
                foreach ([true, false] as $has_role) {
                    $user = userOf($user_corporation_id, $is_compliant);
                    if ($membership !== null) {
                        RoleMembership::create(['role_id' => $role->id, 'entity_type' => User::class, 'entity_id' => $user->id, ...$membership]);
                    }
                    if ($has_role) {
                        $user->assignRole($role);
                    }
                }
            }
        }
    }

    $cacheEveryone = fn () => User::pluck('id')->each(fn (int $user_id) => Cache::put(CanUserService::userPermissionCacheKey($user_id), []));

    $cacheEveryone();
    $before = roleStates($role);
    DB::beginTransaction();
    (new RoleMemberSync)->handle();
    $expected = roleStates($role);
    DB::rollBack();
    $cacheEveryone();

    expect($expected)->not->toEqual($before);

    $actual = $before;
    foreach (User::orderBy('id')->get()->split(2) as $users) {
        foreach ($users as $user) {
            new UserRoleSync($user)->handle();
            $actual[$user->id] = $expected[$user->id];
        }

        expect(roleStates($role))->toEqual($actual);
    }
})->with(RoleType::cases())->with([
    'one corporation' => null,
    'open to all' => AbstractRoleService::EVERYONE_CORPORATION_ID,
    'a corporation without users' => 98_999_999,
]);

it('syncs every role of the user', function () {
    $corporation_id = $this->test_character->corporation_id;
    $gained = roleOfType(RoleType::AUTOMATIC, $corporation_id);
    $lost = roleOfType(RoleType::AUTOMATIC, $corporation_id + 1);
    $this->test_user->assignRole($lost);

    new UserRoleSync($this->test_user)->handle();

    expect($this->test_user->fresh()->roles->pluck('id')->all())->toBe([$gained->id]);
});

it('takes the role from a manually added member without the scopes and gives it back with them', function () {
    requireScopeFromEveryone();
    $role = roleOfType(RoleType::MANUAL);
    $user = userOf($this->test_character->corporation_id, is_compliant: false);
    RoleMembership::create(['role_id' => $role->id, 'entity_type' => User::class, 'entity_id' => $user->id, 'status' => RoleMembershipStatus::ACTIVE]);
    $user->assignRole($role);

    new UserRoleSync($user)->handle();
    expect($user->fresh()->hasRole($role))->toBeFalse()
        ->and(RoleMembership::sole()->status)->toBe('inactive');

    RefreshToken::find($user->characterUsers()->sole()->character_id)->update(['scopes' => [REQUIRED_SCOPE]]);
    new UserRoleSync($user)->handle();
    expect($user->fresh()->hasRole($role))->toBeTrue()
        ->and(RoleMembership::sole()->status)->toBe('active');
});

it('is queued once per user', function () {
    $other_user = User::factory()->create();

    UserRoleSync::dispatch($this->test_user);
    UserRoleSync::dispatch($this->test_user);
    UserRoleSync::dispatch($other_user);

    Queue::assertPushed(UserRoleSync::class, 2);
});

it('queues a login that arrives while the sync of the same user runs', function () {
    // The lock of the second job stays, so it must not outlive the test in Redis.
    config(['queue.default' => 'redis', 'cache.default' => 'array']);
    app()->forgetInstance('queue');
    app()->forgetInstance('cache.store');
    Queue::clearResolvedInstance('queue');
    $this->artisan('queue:clear', ['connection' => 'redis', '--queue' => 'user-role-sync', '--force' => true]);
    roleOfType(RoleType::MANUAL);
    $has_logged_in = false;
    Role::retrieved(function () use (&$has_logged_in): void {
        if (! $has_logged_in) {
            $has_logged_in = true;
            UserRoleSync::dispatch($this->test_user)->onQueue('user-role-sync');
        }
    });

    UserRoleSync::dispatch($this->test_user)->onQueue('user-role-sync');
    Queue::pop('user-role-sync')->fire();

    expect($has_logged_in)->toBeTrue()
        ->and(Queue::size('user-role-sync'))->toBe(1);
});

it('tags the job with its user id for horizon', function () {
    expect(new UserRoleSync($this->test_user)->tags())->toBe(['Sync Roles of User', "user_id:{$this->test_user->id}"]);
});
