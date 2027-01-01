<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Seatplus\Auth\Http\Actions\EraseUserAction;
use Seatplus\Auth\Models\AccessControl\RoleMembership;
use Seatplus\Auth\Models\CharacterUser;
use Seatplus\Auth\Models\Permissions\Role;
use Seatplus\Auth\Models\User;
use Seatplus\Auth\Services\Permissions\CanUserService;

it('erases the account with its links, roles and permissions, and no other account', function () {
    $otherUser = Event::fakeFor(fn () => User::factory()->create());
    $role = Role::create(['name' => 'Member', 'type' => 'manual']);

    foreach ([$this->test_user, $otherUser] as $user) {
        $user->assignRole($role);
        RoleMembership::query()->create(['role_id' => $role->id, 'entity_type' => User::class, 'entity_id' => $user->id, 'status' => 'active']);
    }

    assignPermissionToTestUser('superuser');
    Cache::put(CanUserService::userPermissionCacheKey($this->test_user->id), ['cached']);

    new EraseUserAction()->execute($this->test_user);

    expect(User::query()->pluck('id')->all())->toBe([$otherUser->id])
        ->and(CharacterUser::query()->distinct()->pluck('user_id')->all())->toBe([$otherUser->id])
        ->and(RoleMembership::query()->pluck('entity_id')->all())->toBe([$otherUser->id])
        ->and(DB::table('model_has_roles')->pluck('model_id')->all())->toBe([$otherUser->id])
        ->and(DB::table('model_has_permissions')->count())->toBe(0)
        ->and(Cache::has(CanUserService::userPermissionCacheKey($this->test_user->id)))->toBeFalse();
});
