<?php

use Illuminate\Events\CallQueuedListener;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Seatplus\Auth\Enums\RoleType;
use Seatplus\Auth\Jobs\RoleMemberSync;
use Seatplus\Auth\Listeners\ReactOnCharacterEnteredDoomheim;
use Seatplus\Auth\Models\CharacterUser;
use Seatplus\Auth\Models\Permissions\Role;
use Seatplus\Auth\Models\User;
use Seatplus\Auth\Services\Permissions\CanUserService;
use Seatplus\Auth\Services\Roles\ManualRoleService;
use Seatplus\Auth\Services\SsoScopes\IsUserCompliantService;
use Seatplus\EsiClient\EsiClient;
use Seatplus\EsiSchema\Contracts\EsiRawResponse;
use Seatplus\Eveapi\Events\CharacterEnteredDoomheim;
use Seatplus\Eveapi\Jobs\Character\CharacterAffiliationJob;
use Seatplus\Eveapi\Models\Character\CharacterInfo;

beforeEach(function () {
    // Only the listener runs; the follow-up jobs of the affiliation job stay faked.
    Queue::fake()->except([CallQueuedListener::class]);
});

function pullAffiliation(int $character_id, int $corporation_id = 1000001): void
{
    $esi = Mockery::mock(EsiClient::class);
    $esi->shouldReceive('assertScope')->andReturnNull();
    $esi->shouldReceive('invoke')->andReturn(new EsiRawResponse(
        data: [(object) ['character_id' => $character_id, 'corporation_id' => $corporation_id]],
        isCachedLoad: false,
        pages: 1,
        rateLimitRemaining: null,
    ));
    app()->instance(EsiClient::class, $esi);

    app()->call([new CharacterAffiliationJob($character_id), 'handle']);
}

it('deactivates user if character is doomsheimed', function () {
    expect($this->test_user)
        ->active->toBeTrue()
        ->characters->toHaveCount(1);

    // doomheim the character
    pullAffiliation($this->test_user->characters->first()->character_id);

    expect($this->test_user->refresh())
        ->active->toBeFalsy();
});

it('splits secondary user to a new user if doomsheimed', function () {
    $user = $this->test_user;
    $user->main_character_id = $this->test_character->character_id;
    $user->save();

    $character_user = CharacterUser::factory()
        ->create(['user_id' => $this->test_user->id]);

    expect($this->test_user->refresh())
        ->active->toBeTruthy()
        ->characters->toHaveCount(2)
        ->main_character_id->toBeInt()->toBe($this->test_character->character_id)
        ->main_character_id->not()->toBe($character_user->character_id);

    // doomheim the character
    pullAffiliation($character_user->character_id);

    // original user should still be active
    expect($this->test_user->refresh())
        ->active->toBeTruthy()
        ->main_character_id->toBeInt()->toBe($this->test_character->character_id)
        ->characters->toHaveCount(1);
});

it('splits primary user to a new user if doomsheimed', function () {
    $user = $this->test_user;
    $user->main_character_id = $this->test_character->character_id;
    $user->save();

    $character_user = CharacterUser::factory()
        ->create(['user_id' => $this->test_user->id]);

    expect($this->test_user->refresh())
        ->active->toBeTruthy()
        ->characters->toHaveCount(2)
        ->main_character_id->toBeInt()->toBe($this->test_character->character_id)
        ->main_character_id->not()->toBe($character_user->character_id);

    expect(User::all())->toHaveCount(1);

    // doomheim the character
    pullAffiliation($this->test_character->character_id);

    expect(User::all())->toHaveCount(2);

    // original user should still be active
    expect($user->refresh())
        ->active->toBeTruthy()
        ->main_character_id->toBeInt()->not()->toBe($this->test_character->character_id)
        ->main_character_id->toBeInt()->toBe($character_user->character_id)
        ->characters->toHaveCount(1);

    expect(User::firstWhere('main_character_id', '<>', $character_user->character_id))
        ->active->toBeFalsy()
        ->main_character_id->toBeInt()->toBe($this->test_character->character_id)
        ->main_character_id->toBeInt()->not()->toBe($character_user->character_id)
        ->characters->toHaveCount(1);
});

it('makes the character that has belonged to the account longest the main one', function () {
    $this->test_user->changeMainCharacter($this->test_character->character_id);
    foreach ([90000001 => 1, 90000003 => 9, 90000002 => 9] as $character_id => $days_ago) {
        CharacterUser::factory()->create([
            'user_id' => $this->test_user->id,
            'character_id' => CharacterInfo::factory()->create(['character_id' => $character_id])->character_id,
            'created_at' => now()->startOfDay()->subDays($days_ago),
        ]);
    }
    Cache::put(CanUserService::userPermissionCacheKey($this->test_user->id), ['owned_character_ids' => [$this->test_character->character_id]]);

    pullAffiliation($this->test_character->character_id);

    expect($this->test_user->refresh()->main_character_id)->toBe(90000002)
        ->and($this->test_user->characterUsers()->count())->toBe(3)
        ->and(Cache::has(CanUserService::userPermissionCacheKey($this->test_user->id)))->toBeFalse();
});

it('does not deactivate an account whose other characters are not loaded yet', function () {
    CharacterUser::factory()->create(['user_id' => $this->test_user->id, 'character_id' => 90000001]);
    CharacterInfo::destroy(90000001);

    pullAffiliation($this->test_character->character_id);

    expect($this->test_user->refresh()->active)->toBeTrue()
        ->and($this->test_user->characterUsers()->pluck('character_id')->all())->toBe([90000001]);
});

it('handles a character only once', function () {
    $alt = CharacterUser::factory()->create(['user_id' => $this->test_user->id]);
    pullAffiliation($alt->character_id);
    $user = $alt->fresh()->user;
    $user->update(['active' => true]);

    pullAffiliation($alt->character_id);

    expect($user->fresh()->active)->toBeTrue()
        ->and(User::count())->toBe(2);
});

it('gives the same result when the event arrives twice', function () {
    $alt = CharacterUser::factory()->create(['user_id' => $this->test_user->id]);

    event(new CharacterEnteredDoomheim($alt->character_id));
    event(new CharacterEnteredDoomheim($alt->character_id));

    expect(User::count())->toBe(2)
        ->and($alt->fresh()->user)->active->toBeFalse()->main_character_id->toBe($alt->character_id)
        ->and($this->test_user->refresh()->active)->toBeTrue();
});

it('ignores a character without a user', function () {
    Queue::fake();
    pullAffiliation(90000001);
    Queue::assertNotPushed(CallQueuedListener::class);

    // The character can lose its user while the listener waits in the queue.
    (new ReactOnCharacterEnteredDoomheim)->handle(new CharacterEnteredDoomheim(90000001));

    expect(User::sole()->active)->toBeTrue();
});

it('keeps a user with a deleted alt compliant and in the role', function () {
    createCorporationSsoScope(['esi-skills.read_skills.v1'], 'user');
    createRefreshTokenWithScopes(['esi-skills.read_skills.v1']);
    $this->test_user->changeMainCharacter($this->test_character->character_id);
    $alt = CharacterUser::factory()->create(['user_id' => $this->test_user->id]);
    $role = Role::create(['name' => 'role', 'type' => RoleType::MANUAL]);
    new ManualRoleService($role)->addMember($this->test_user);
    $this->test_user->assignRole($role);
    // EVE revokes the token of a deleted character.
    $alt->character->refreshToken()->delete();
    expect((new IsUserCompliantService)->check($this->test_user->fresh()))->toBeFalse();

    pullAffiliation($alt->character_id);
    (new RoleMemberSync)->handle();

    expect((new IsUserCompliantService)->check($this->test_user->fresh()))->toBeTrue()
        ->and($this->test_user->fresh()->hasRole($role))->toBeTrue();
});
