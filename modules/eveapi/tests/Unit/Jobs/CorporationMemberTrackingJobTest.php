<?php

use Seatplus\EsiClient\EsiClient;
use Seatplus\Eveapi\Jobs\Corporation\CorporationMemberTrackingJob;
use Seatplus\Eveapi\Models\Corporation\CorporationMemberTracking;

it('returns early if resonse is cached', function () {
    $esi = Mockery::mock(EsiClient::class);
    mockEsiTransport($esi, makeEsiResult([], isCachedLoad: true));

    $job = new CorporationMemberTrackingJob(12345);
    $job->executeJob($esi);

    expect(CorporationMemberTracking::query()->count())->toEqual(0);
});

it('stores more members than one statement can bind', function () {
    Queue::fake();
    updateRefreshTokenScopes(testCharacter()->refreshToken, ['esi-corporations.track_members.v1'])->save();
    updateCharacterRoles(['Director']);
    $corporationId = testCharacter()->corporation->corporation_id;

    $members = array_map(fn (int $characterId) => (object) [
        'character_id' => $characterId,
        'location_id' => 60000001,
        'ship_type_id' => 670,
    ], range(1, 6554));

    $esi = Mockery::mock(EsiClient::class);
    mockEsiTransport($esi, makeEsiResult($members));

    new CorporationMemberTrackingJob($corporationId)->executeJob($esi);

    expect(CorporationMemberTracking::where('corporation_id', $corporationId)->count())->toBe(6554);
});
