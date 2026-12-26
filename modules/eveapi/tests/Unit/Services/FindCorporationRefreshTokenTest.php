<?php

use Illuminate\Support\Facades\Event;
use Seatplus\Eveapi\Models\Character\CharacterAffiliation;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Character\CharacterRole;
use Seatplus\Eveapi\Models\RefreshToken;
use Seatplus\Eveapi\Services\FindCorporationRefreshToken;

it('returns no RefreshToken if character has no role', function () {
    $corporationId = testCharacter()->corporation_id;
    $scope = 'esi-corporations.read_corporation_membership.v1';
    $role = 'Director';

    updateRefreshTokenScopes(testCharacter()->refreshToken, [$scope])->save();

    $refreshToken = (new FindCorporationRefreshToken)($corporationId, $scope, $role);

    expect($refreshToken)->toBeNull();
});

it('returns RefreshToken when character has matching scope and role', function () {
    $corporationId = testCharacter()->corporation_id;
    $scope = 'esi-corporations.read_corporation_membership.v1';

    updateRefreshTokenScopes(testCharacter()->refreshToken, [$scope])->save();

    CharacterRole::updateOrCreate(
        ['character_id' => testCharacter()->character_id],
        ['roles' => ['Director']],
    );

    $refreshToken = (new FindCorporationRefreshToken)($corporationId, $scope, 'Director');

    expect($refreshToken)->not->toBeNull();
});

it('returns RefreshToken when roles array is empty', function () {
    $corporationId = testCharacter()->corporation_id;
    $scope = 'esi-corporations.read_corporation_membership.v1';

    updateRefreshTokenScopes(testCharacter()->refreshToken, [$scope])->save();

    $refreshToken = (new FindCorporationRefreshToken)($corporationId, $scope, []);

    expect($refreshToken)->not->toBeNull();
});

it('returns null when no token has the required scope', function () {
    $corporationId = testCharacter()->corporation_id;

    $refreshToken = (new FindCorporationRefreshToken)(
        $corporationId,
        'esi-some.scope.that.does.not.exist.v1',
        []
    );

    expect($refreshToken)->toBeNull();
});

it('loads only the token it returns', function () {
    $scope = 'esi-corporations.track_members.v1';
    $corporationId = $this->test_character->corporation_id;
    $characters = Event::fakeFor(fn () => CharacterInfo::factory()->count(4)->create());
    $characterIds = $characters->pluck('character_id');
    CharacterAffiliation::query()->whereIn('character_id', $characterIds)->update(['corporation_id' => $corporationId]);
    RefreshToken::query()->update(['scopes' => json_encode([$scope])]);
    $director = $characterIds->last();
    CharacterRole::query()->updateOrCreate(['character_id' => $director], ['roles' => ['Director']]);

    $loaded = [];
    RefreshToken::retrieved(function (RefreshToken $token) use (&$loaded) {
        $loaded[] = $token->character_id;
    });

    expect((new FindCorporationRefreshToken)($corporationId, $scope, ['Accountant', 'Junior_Accountant'])->character_id)->toBe($director)
        ->and($loaded)->toBe([$director]);
});

it('ignores tokens of other corporations and deleted tokens', function () {
    $scope = 'esi-corporations.track_members.v1';
    $corporationId = $this->test_character->corporation_id;
    Event::fakeFor(fn () => CharacterInfo::factory()->create());
    RefreshToken::query()->update(['scopes' => json_encode([$scope])]);
    $this->test_character->refreshToken->delete();

    expect((new FindCorporationRefreshToken)($corporationId, $scope, []))->toBeNull();
});
