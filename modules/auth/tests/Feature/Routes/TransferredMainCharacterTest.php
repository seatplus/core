<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Seatplus\Auth\Enums\RoleType;
use Seatplus\Auth\Jobs\UserRoleSync;
use Seatplus\Auth\Models\AccessControl\RoleMembership;
use Seatplus\Auth\Models\CharacterUser;
use Seatplus\Auth\Models\Permissions\Role;
use Seatplus\Auth\Models\User;
use Seatplus\Auth\Services\Permissions\CanUserService;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;

beforeEach(function () {
    $this->test_user->changeMainCharacter($this->test_character->character_id);
});

function ownCharacter(User $user, int $days_ago, ?int $character_id = null): int
{
    return CharacterUser::factory()->create([
        'user_id' => $user->id,
        'created_at' => now()->startOfDay()->subDays($days_ago),
        ...($character_id ? ['character_id' => $character_id] : []),
    ])->character_id;
}

function loginAsNewOwner(int $character_id): void
{
    $provider = Mockery::mock(Provider::class);
    $provider->shouldReceive('user')->andReturn(createSocialiteUser($character_id, config('eveapi.scopes.minimum')));
    Socialite::shouldReceive('driver')->with('eveonline')->andReturn($provider);
    session(['sso_scopes' => config('eveapi.scopes.minimum')]);

    test()->get(route('auth.eve.callback'))->assertRedirect()->assertSessionHas('success');
}

it('logs in the new owner of a main character and gives the old account its remaining one', function () {
    $remaining = ownCharacter($this->test_user, days_ago: 1);

    loginAsNewOwner($this->test_character->character_id);

    expect(auth()->id())->not->toBe($this->test_user->id)
        ->and(auth()->user())->main_character_id->toBe($this->test_character->character_id)
        ->and(auth()->user()->characterUsers()->pluck('character_id')->all())->toBe([$this->test_character->character_id])
        ->and($this->test_user->refresh())->main_character_id->toBe($remaining)->active->toBeTrue()
        ->and($this->test_user->characterUsers()->pluck('character_id')->all())->toBe([$remaining]);
});

it('picks the character that has belonged to the account longest', function () {
    ownCharacter($this->test_user, days_ago: 1, character_id: 90000001);
    ownCharacter($this->test_user, days_ago: 9, character_id: 90000003);
    ownCharacter($this->test_user, days_ago: 9, character_id: 90000002);

    loginAsNewOwner($this->test_character->character_id);

    expect($this->test_user->refresh()->main_character_id)->toBe(90000002);
});

it('adds a transferred main character to the account of a new owner who is logged in', function () {
    $remaining = ownCharacter($this->test_user, days_ago: 1);
    $new_owner = User::factory()->create();
    $main_character_id = $new_owner->main_character_id;

    $this->actingAs($new_owner);
    loginAsNewOwner($this->test_character->character_id);

    expect(auth()->id())->toBe($new_owner->id)
        ->and($new_owner->refresh()->main_character_id)->toBe($main_character_id)
        ->and(CharacterUser::find($this->test_character->character_id)->user_id)->toBe($new_owner->id)
        ->and($this->test_user->refresh()->main_character_id)->toBe($remaining);
});

it('keeps the main character of a user who adds it again with a new owner hash', function () {
    ownCharacter($this->test_user, days_ago: 1);

    $this->actingAs($this->test_user);
    loginAsNewOwner($this->test_character->character_id);

    expect($this->test_user->refresh()->main_character_id)->toBe($this->test_character->character_id)
        ->and($this->test_user->characterUsers()->count())->toBe(2);
});

it('leaves an account without a main character when its only one is transferred', function () {
    loginAsNewOwner($this->test_character->character_id);

    expect($this->test_user->refresh()->main_character_id)->toBeNull();
});

it('keeps the main character when another one is transferred', function () {
    $transferred = ownCharacter($this->test_user, days_ago: 1);

    loginAsNewOwner($transferred);

    expect($this->test_user->refresh()->main_character_id)->toBe($this->test_character->character_id);
});

it('ends the access of the old account to a transferred character at once', function (bool $is_main) {
    $other = ownCharacter($this->test_user, days_ago: 1);
    $transferred = $is_main ? $this->test_character->character_id : $other;
    Cache::put(CanUserService::userPermissionCacheKey($this->test_user->id), ['owned_character_ids' => [$transferred]]);

    loginAsNewOwner($transferred);

    expect(Cache::has(CanUserService::userPermissionCacheKey($this->test_user->id)))->toBeFalse();
})->with(['main character' => true, 'other character' => false]);

it('takes the roles of a transferred character from the old account', function () {
    $role = Role::create(['name' => 'role', 'type' => RoleType::AUTOMATIC]);
    RoleMembership::create(['role_id' => $role->id, 'entity_type' => CorporationInfo::class, 'entity_id' => $this->test_character->corporation_id]);
    new UserRoleSync($this->test_user)->handle();
    expect($this->test_user->fresh()->hasRole($role))->toBeTrue();

    loginAsNewOwner($this->test_character->character_id);
    Queue::pushed(UserRoleSync::class)->each(fn (UserRoleSync $job) => $job->handle());

    expect($this->test_user->fresh()->hasRole($role))->toBeFalse()
        ->and(auth()->user()->fresh()->hasRole($role))->toBeTrue();
});
