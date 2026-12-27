<?php

use Illuminate\Support\Facades\Cache;
use Seatplus\Auth\Models\CharacterUser;
use Seatplus\Auth\Models\User;
use Seatplus\Auth\Services\Permissions\CanUserService;
use Seatplus\Eveapi\Models\Character\CharacterAffiliation;
use Seatplus\Eveapi\Models\Character\CharacterInfo;

it('deactivates user if character is doomsheimed', function () {
    expect($this->test_user)
        ->active->toBeTrue()
        ->characters->toHaveCount(1);

    $character_affiliation = CharacterAffiliation::firstWhere('character_id', $this->test_user->characters->first()->character_id);

    // doomheim the character
    $character_affiliation->corporation_id = 1000001;
    $character_affiliation->save();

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
    $character_affiliation = CharacterAffiliation::firstWhere('character_id', $character_user->character_id);
    $character_affiliation->corporation_id = 1000001;
    $character_affiliation->save();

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
    $character_affiliation = CharacterAffiliation::firstWhere('character_id', $this->test_character->character_id);
    $character_affiliation->corporation_id = 1000001;
    $character_affiliation->save();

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

    CharacterAffiliation::firstWhere('character_id', $this->test_character->character_id)->update(['corporation_id' => 1000001]);

    expect($this->test_user->refresh()->main_character_id)->toBe(90000002)
        ->and($this->test_user->characterUsers()->count())->toBe(3)
        ->and(Cache::has(CanUserService::userPermissionCacheKey($this->test_user->id)))->toBeFalse();
});
