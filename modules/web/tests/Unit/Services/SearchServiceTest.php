<?php

use Seatplus\EsiClient\EsiClient;
use Seatplus\Eveapi\Models\Universe\System;
use Seatplus\Eveapi\Services\Esi\RefreshTokenGrantService;
use Seatplus\Web\Services\SearchService;

it('searches esi with a scoped token and returns the raw result', function () {
    $token = $this->test_character->refreshToken;
    resolve(RefreshTokenGrantService::class)->store($token->character_id, 'refresh', 'access', 1200, ['esi-search.search_structures.v1']);

    $system = System::factory()->create(['name' => 'jita']);

    $esi = Mockery::mock(EsiClient::class);
    mockEsiTransport($esi, makeEsiResult((object) [
        'solar_system' => [$system->system_id],
    ]));

    $result = (new SearchService)->execute($esi, $token, ['solar_system'], 'jit');

    expect($result->solar_system)->toEqual([$system->system_id]);
});

it('caches only the character id and follows the scopes of the token', function () {
    $this->actingAs($this->test_user);
    $token = $this->test_character->refreshToken;
    updateRefreshTokenWithScopes($token, ['esi-search.search_structures.v1']);

    expect(SearchService::getTokenFromCurrentUser()->is($token))->toBeTrue()
        ->and(cache("esi-search-character:{$this->test_user->id}"))->toBe($token->character_id)
        ->and(SearchService::getTokenFromCurrentUser()->is($token))->toBeTrue();

    updateRefreshTokenWithScopes($token, []);

    expect(SearchService::getTokenFromCurrentUser())->toBeNull();
});
