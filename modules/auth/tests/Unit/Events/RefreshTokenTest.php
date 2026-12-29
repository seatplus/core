<?php

use Illuminate\Support\Facades\Cache;
use Seatplus\Auth\Models\CharacterUser;
use Seatplus\Eveapi\Models\RefreshToken;
use Seatplus\Eveapi\Services\Esi\RefreshTokenGrantService;

it('forgets user permission object when a new character is added', function () {
    $user_id = $this->test_user->id;

    Cache::spy();

    $character_user = CharacterUser::factory()->create([
        'user_id' => $user_id,
        'character_id' => faker()->randomNumber(5),
    ]);

    RefreshToken::factory()->create(['character_id' => $character_user->character_id]);

    Cache::shouldHaveReceived('forget')
        ->once()
        ->with("user_permissions_{$user_id}");
});

it('forgets user permission object when refresh_token scopes are updated', function () {
    $user_id = $this->test_user->id;

    Cache::put("user_permissions_{$user_id}", ['cached']);

    resolve(RefreshTokenGrantService::class)->store($this->test_character->character_id, 'refresh', 'access', 1200, ['foo', 'bar']);

    expect(Cache::has("user_permissions_{$user_id}"))->toBeFalse();
});
