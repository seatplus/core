<?php

use Seatplus\EsiClient\EsiClient;
use Seatplus\Eveapi\Models\Alliance\AllianceInfo;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;
use Seatplus\Web\Services\GetEntityFromId;

test('happy path', function () {
    $character = CharacterInfo::factory()->create();

    $character_affiliation = $character->characterAffiliation;

    $expected_result = [
        'id' => $character_affiliation->character_id,
        'character_id' => $character_affiliation->character_id,
        'name' => $character_affiliation->character->name,
        'corporation' => [
            'name' => $character_affiliation->corporation->name,
        ],
        'alliance' => [
            'name' => $character_affiliation->alliance->name,
        ],
    ];

    $cache_key = sprintf('entityById:%s', $character_affiliation->character_id);
    expect(cache($cache_key))->toBeNull();

    $service = new GetEntityFromId($character_affiliation->character_id);

    $result = $service->execute(Mockery::mock(EsiClient::class));

    expect($result)->toEqual($expected_result);

    expect(cache($cache_key))->toEqual($expected_result);
});

test('happy path without alliance', function () {
    $character = CharacterInfo::factory()->create();

    $character_affiliation = $character->characterAffiliation;

    $character_affiliation->alliance_id = null;
    $character_affiliation->save();

    $expected_result = [
        'id' => $character_affiliation->character_id,
        'character_id' => $character_affiliation->character_id,
        'name' => $character_affiliation->character->name,
        'corporation' => [
            'name' => $character_affiliation->corporation->name,
        ],
    ];

    $service = new GetEntityFromId($character_affiliation->character_id);

    $result = $service->execute(Mockery::mock(EsiClient::class));

    expect($result)->toEqual($expected_result);
});

test('happy path via corporation id', function () {
    $character = CharacterInfo::factory()->create();

    $character_affiliation = $character->characterAffiliation;

    $expected_result = [
        'id' => $character_affiliation->corporation_id,
        'corporation_id' => $character_affiliation->corporation_id,
        'name' => $character_affiliation->corporation->name,
        'alliance' => [
            'name' => $character_affiliation->alliance->name,
        ],
    ];

    $service = new GetEntityFromId($character_affiliation->corporation_id);

    $result = $service->execute(Mockery::mock(EsiClient::class));

    expect($result)->toEqual($expected_result);
});

test('happy path via alliance id', function () {
    $character = CharacterInfo::factory()->create();

    $character_affiliation = $character->characterAffiliation;

    $expected_result = [
        'id' => $character_affiliation->alliance_id,
        'alliance_id' => $character_affiliation->alliance_id,
        'name' => $character_affiliation->alliance->name,
    ];

    $service = new GetEntityFromId($character_affiliation->alliance_id);

    $result = $service->execute(Mockery::mock(EsiClient::class));

    expect($result)->toEqual($expected_result);
});

test('unknown character id', function () {
    $alliance = AllianceInfo::factory()->create([
        'alliance_id' => 99_000_000_123,
    ]);

    $corporation = CorporationInfo::factory()->create([
        'alliance_id' => $alliance->alliance_id,
    ]);
    $character = CharacterInfo::factory()->make([
        'corporation_id' => $corporation->corporation_id,
    ]);

    $esi_mock_return_data = [
        'alliance_id' => $alliance->alliance_id,
        'character_id' => $character->character_id,
        'corporation_id' => $corporation->corporation_id,
        'faction_id' => null,
    ];

    $body = [
        (object) array_merge($esi_mock_return_data, [
            'id' => $character->character_id,
            'name' => $character->name,
            'category' => 'character',
        ]),
    ];

    $esi = Mockery::mock(EsiClient::class);
    mockEsiTransport($esi, makeEsiResult($body));

    $expected_result = [
        'id' => $character->character_id,
        'character_id' => $character->character_id,
        'name' => $character->name,
        'corporation' => [
            'name' => $corporation->name,
        ],
        'alliance' => [
            'name' => $alliance->name,
        ],
    ];

    $service = new GetEntityFromId($character->character_id);

    $result = $service->execute($esi);

    expect($result)->toEqual($expected_result);
});

test('unknown corporation id without an alliance', function () {
    // ESI leaves alliance_id out of the answer for a corporation without an alliance.
    $corporation = (object) ['id' => 98_000_123, 'name' => 'Lone Corporation', 'category' => 'corporation'];

    $esi = Mockery::mock(EsiClient::class);
    $esi->shouldReceive('invoke')->with('post', '/universe/names/', Mockery::any(), Mockery::any(), Mockery::any())
        ->andReturn(makeEsiRawResponse(makeEsiResult([$corporation])));
    $esi->shouldReceive('invoke')->with('get', '/corporations/{corporation_id}/', Mockery::any())
        ->andReturn(makeEsiRawResponse(makeEsiResult((object) ['name' => 'Lone Corporation'])));

    expect((new GetEntityFromId(98_000_123))->execute($esi))->toEqual([
        'id' => 98_000_123,
        'corporation_id' => 98_000_123,
        'name' => 'Lone Corporation',
    ]);
});
