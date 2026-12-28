<?php

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Seatplus\EsiClient\DataTransferObjects\EsiResponse;
use Seatplus\EsiClient\EsiClient;
use Seatplus\EsiClient\Exceptions\RequestFailedException;
use Seatplus\Eveapi\Events\CharacterEnteredDoomheim;
use Seatplus\Eveapi\Events\CharacterFirstAffiliated;
use Seatplus\Eveapi\Jobs\Alliances\AllianceInfoJob;
use Seatplus\Eveapi\Jobs\Character\CharacterAffiliationJob;
use Seatplus\Eveapi\Jobs\Corporation\CorporationInfoJob;
use Seatplus\Eveapi\Models\Alliance\AllianceInfo;
use Seatplus\Eveapi\Models\Character\CharacterAffiliation;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;
use Seatplus\Eveapi\Models\RefreshToken;

it('handles follow-up job', function (string $jobClass, array $configuration = [], bool $pushed = true) {
    Queue::fake();
    Queue::assertNothingPushed();

    $characterId = CharacterAffiliation::factory()->make()->character_id;
    $characterId = Arr::get($configuration, 'character_id', $characterId);

    $character = CharacterInfo::factory()->create([
        'character_id' => $characterId,
    ]);
    $character->characterAffiliation()->delete();

    $attributes = array_merge([
        'character_id' => $characterId,
    ], Arr::only($configuration, ['alliance_id', 'corporation_id']));

    $characterAffiliation = CharacterAffiliation::factory()->create([
        'character_id' => $character->character_id,
        ...$attributes,
    ]);

    $esi = Mockery::mock(EsiClient::class);
    mockEsiTransport($esi, makeEsiResult([(object) $characterAffiliation->toArray()]));

    if ($jobClass === CorporationInfoJob::class && $pushed) {
        $characterAffiliation->corporation()->delete();
    }

    $job = new CharacterAffiliationJob($characterId);
    $job->executeJob($esi);

    if ($pushed) {
        Queue::assertPushedOn('high', $jobClass);
    } else {
        Queue::assertNotPushed($jobClass);
    }
})->with([
    'dispatching alliance job, if alliance is unknown' => [AllianceInfoJob::class, ['alliance_id' => 123456]],
    'not dispatching alliance job, if no alliance ' => [AllianceInfoJob::class, ['alliance_id' => null], false],
    'not dispatching alliance job, if alliance is known ' => fn () => [
        AllianceInfoJob::class,
        ['alliance_id' => AllianceInfo::factory()->create()->alliance_id],
        false,
    ],
    'dispatching corporation job, if corporation is unknown' => [CorporationInfoJob::class],
    'not dispatching corporation job, if corporation is known' => fn () => [
        CorporationInfoJob::class,
        ['corporation_id' => CorporationInfo::factory()->create()->corporation_id],
        false,
    ],
]);

it('applies binary search and caches it if one id is invalid', function () {
    Queue::fake();

    CharacterAffiliation::query()->delete();
    $mockData = CharacterAffiliation::factory()->make();

    $ids = [123456789, $mockData->character_id];

    $exceptionMock = Mockery::mock(Exception::class);
    $exceptionMock->shouldReceive('getResponse->getReasonPhrase')->andReturn('Invalid character ID');
    $exception = new RequestFailedException($exceptionMock, new EsiResponse(json_encode([]), [], 'now', 200));

    $esi = Mockery::mock(EsiClient::class);
    $esi->shouldReceive('withToken')->andReturnSelf();
    $esi->shouldReceive('assertScope')->andReturnNull();
    $esi->shouldReceive('invoke')
        ->once()->ordered()->andThrow($exception);
    $esi->shouldReceive('invoke')
        ->once()->ordered()->andThrow($exception);
    $esi->shouldReceive('invoke')
        ->once()->ordered()->andReturn(makeEsiRawResponse(makeEsiResult([(object) $mockData->toArray()])));

    $job = new CharacterAffiliationJob($ids);
    $job->executeJob($esi);

    expect(cache('invalid_character_ids'))->toBe([123456789])
        ->and(CharacterAffiliation::all())->toHaveCount(1)
        ->and(CharacterAffiliation::first())->character_id
        ->toBe($mockData->character_id);
});

it('skips db write when character affiliation response is a cached load', function () {
    CharacterAffiliation::query()->delete();
    $mockData = CharacterAffiliation::factory()->make();

    $esi = Mockery::mock(EsiClient::class);
    mockEsiTransport($esi, makeEsiResult([(object) $mockData->toArray()], isCachedLoad: true));

    $job = new CharacterAffiliationJob($mockData->character_id);
    $job->executeJob($esi);

    expect(CharacterAffiliation::count())->toBe(0);
});

it('reports only the characters that are newly in Doomheim', function () {
    Queue::fake();
    Event::fake([CharacterEnteredDoomheim::class]);
    foreach ([1 => 98000001, 2 => 1000001, 3 => 98000001] as $characterId => $corporationId) {
        CharacterAffiliation::factory()->create(['character_id' => $characterId, 'corporation_id' => $corporationId]);
    }
    $esi = Mockery::mock(EsiClient::class);
    mockEsiTransport($esi, makeEsiResult([
        (object) ['character_id' => 1, 'corporation_id' => 1000001],
        (object) ['character_id' => 2, 'corporation_id' => 1000001],
        (object) ['character_id' => 3, 'corporation_id' => 98000002],
        (object) ['character_id' => 4, 'corporation_id' => 1000001],
    ]));

    new CharacterAffiliationJob([1, 2, 3, 4])->executeJob($esi);

    expect(Event::dispatched(CharacterEnteredDoomheim::class)->flatten()->pluck('characterId')->all())->toEqualCanonicalizing([1, 4]);

    new CharacterAffiliationJob([1, 2, 3, 4])->executeJob($esi);

    Event::assertDispatchedTimes(CharacterEnteredDoomheim::class, 2);
});

it('reports a character in Doomheim only after the commit', function (bool $commits) {
    Queue::fake();
    $handled = 0;
    Event::listen(CharacterEnteredDoomheim::class, function () use (&$handled): void {
        $handled++;
    });
    $esi = Mockery::mock(EsiClient::class);
    mockEsiTransport($esi, makeEsiResult([(object) ['character_id' => 1, 'corporation_id' => 1000001]]));

    DB::beginTransaction();
    new CharacterAffiliationJob(1)->executeJob($esi);
    expect($handled)->toBe(0);
    $commits ? DB::commit() : DB::rollBack();

    expect($handled)->toBe($commits ? 1 : 0);
})->with(['commit' => true, 'rollback' => false]);

it('reports only the first affiliation of a registered character', function () {
    Queue::fake();
    Event::fake([CharacterFirstAffiliated::class]);
    [$new, $known, $withoutToken] = CharacterInfo::factory()->count(3)->create()->pluck('character_id')->all();
    CharacterAffiliation::whereKey([$new, $withoutToken])->delete();
    RefreshToken::find($withoutToken)->forceDelete();
    $withoutInfo = RefreshToken::factory()->create()->character_id;
    $ids = [$new, $known, $withoutToken, $withoutInfo];
    $esi = Mockery::mock(EsiClient::class);
    mockEsiTransport($esi, makeEsiResult(array_map(fn (int $id): object => (object) ['character_id' => $id, 'corporation_id' => 98000001], $ids)));

    new CharacterAffiliationJob($ids)->executeJob($esi);
    new CharacterAffiliationJob($ids)->executeJob($esi);

    expect(Event::dispatched(CharacterFirstAffiliated::class)->flatten()->pluck('characterId')->all())->toBe([$new]);
});

it('reports a registered character whose affiliation was known before', function (bool $isAffiliated, bool $hasToken) {
    Queue::fake();
    Event::fake([CharacterFirstAffiliated::class]);
    if ($isAffiliated) {
        CharacterAffiliation::factory()->create(['character_id' => 1]);
    }
    if ($hasToken) {
        RefreshToken::factory()->create(['character_id' => 1]);
    }

    CharacterInfo::create(CharacterInfo::factory()->raw(['character_id' => 1]));

    Event::assertDispatchedTimes(CharacterFirstAffiliated::class, $isAffiliated && $hasToken ? 1 : 0);
})->with([
    'affiliated and registered' => [true, true],
    'not affiliated yet' => [false, true],
    'not registered' => [true, false],
]);

it('reports the first affiliation only after the commit', function (bool $commits) {
    Queue::fake();
    $handled = 0;
    Event::listen(CharacterFirstAffiliated::class, function () use (&$handled): void {
        $handled++;
    });
    $characterId = CharacterInfo::factory()->create()->character_id;
    CharacterAffiliation::destroy($characterId);
    $esi = Mockery::mock(EsiClient::class);
    mockEsiTransport($esi, makeEsiResult([(object) ['character_id' => $characterId, 'corporation_id' => 98000001]]));

    DB::beginTransaction();
    new CharacterAffiliationJob($characterId)->executeJob($esi);
    expect($handled)->toBe(0);
    $commits ? DB::commit() : DB::rollBack();

    expect($handled)->toBe($commits ? 1 : 0);
})->with(['commit' => true, 'rollback' => false]);
