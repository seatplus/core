<?php

use Seatplus\EsiClient\EsiClient;
use Seatplus\EsiSchema\Responses\CharactersCharacterIdContractsGetItem;
use Seatplus\Eveapi\Jobs\Contracts\CharacterContractItemsJob;
use Seatplus\Eveapi\Jobs\Contracts\CharacterContractsJob;
use Seatplus\Eveapi\Models\Contracts\Contract;
use Seatplus\Eveapi\Models\RefreshToken;

test('returns early if cached', function () {
    $esi = Mockery::mock(EsiClient::class);
    mockEsiTransport($esi, makeEsiResult([], isCachedLoad: true));

    $job = new CharacterContractsJob(1);
    $job->executeJob($esi);

    expect(Contract::count())->toBe(0);
});

it('handles multiple pages and writes all contracts', function () {
    Queue::fake();

    $contract = fn (int $id) => CharactersCharacterIdContractsGetItem::from((object) [
        'contract_id' => $id,
        'acceptor_id' => 0,
        'assignee_id' => 0,
        'availability' => 'personal',
        'date_expired' => now()->addDays(7)->toIso8601String(),
        'date_issued' => now()->toIso8601String(),
        'for_corporation' => false,
        'issuer_corporation_id' => 1000001,
        'issuer_id' => 123,
        'status' => 'outstanding',
        'type' => 'item_exchange',
    ]);

    $page1 = makeEsiRawResponse(makeEsiResult([$contract(1001)], pages: 2));
    $page2 = makeEsiRawResponse(makeEsiResult([$contract(1002)], pages: 2));

    $esi = Mockery::mock(EsiClient::class);
    $esi->shouldReceive('withToken')->andReturnSelf();
    $esi->shouldReceive('assertScope')->andReturnNull();
    $esi->shouldReceive('invoke')->andReturn($page1, $page2);

    $job = new CharacterContractsJob(testCharacter()->character_id);
    $job->executeJob($esi);

    expect(Contract::count())->toBe(2);
});

it('adds follow up jobs to batch if batching', function () {
    // Item-exchange contracts with a volume and no locations: each one needs a
    // CharacterContractItemsJob, none needs a ResolveLocationJob.
    $contract = fn (int $id) => CharactersCharacterIdContractsGetItem::from((object) [
        'contract_id' => $id,
        'acceptor_id' => 0,
        'assignee_id' => 0,
        'availability' => 'personal',
        'date_expired' => now()->addDays(7)->toIso8601String(),
        'date_issued' => now()->toIso8601String(),
        'for_corporation' => false,
        'issuer_corporation_id' => 1000001,
        'issuer_id' => 123,
        'status' => 'outstanding',
        'type' => 'item_exchange',
        'volume' => 100.0,
    ]);

    $esi = Mockery::mock(EsiClient::class);
    mockEsiTransport($esi, makeEsiResult([$contract(2001), $contract(2002)]));

    [$job, $batch] = new CharacterContractsJob(1)->withFakeBatch();

    $job->executeJob($esi);

    expect($batch->added)
        ->toHaveCount(2)
        ->each->toBeInstanceOf(CharacterContractItemsJob::class);

    Queue::assertNothingPushed();
});

it('returns the refresh token', function () {
    $token = RefreshToken::factory()->create();

    $job = new CharacterContractsJob($token->character_id);

    expect($job->getRefreshToken())->toBeInstanceOf(RefreshToken::class);
});

it('stores more contracts than one statement can bind', function () {
    Queue::fake();

    $contracts = array_map(fn (int $id) => (object) [
        'contract_id' => $id,
        'acceptor_id' => 0,
        'assignee_id' => 0,
        'availability' => 'personal',
        'date_expired' => '2021-01-08T00:00:00Z',
        'date_issued' => '2021-01-01T00:00:00Z',
        'for_corporation' => false,
        'issuer_corporation_id' => 1000001,
        'issuer_id' => 123,
        'status' => 'outstanding',
        'type' => 'item_exchange',
    ], range(1, 2731));

    $esi = Mockery::mock(EsiClient::class);
    mockEsiTransport($esi, makeEsiResult($contracts));

    new CharacterContractsJob(testCharacter()->character_id)->executeJob($esi);

    expect(Contract::count())->toBe(2731)
        ->and(testCharacter()->contracts()->count())->toBe(2731);
});

it('runs its write outside the whole-job transaction', function () {
    $job = new CharacterContractsJob(12345);

    expect((fn () => $this->wrapExecuteJobInTransaction())->call($job))->toBeFalse();
});
