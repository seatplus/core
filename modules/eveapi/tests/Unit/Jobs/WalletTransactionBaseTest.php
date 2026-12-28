<?php

use Seatplus\EsiClient\EsiClient;
use Seatplus\EsiSchema\Responses\CharactersCharacterIdWalletTransactionsGetItem;
use Seatplus\Eveapi\Jobs\Universe\ResolveUniverseTypeByIdJob;
use Seatplus\Eveapi\Jobs\Wallet\CharacterWalletTransactionJob;
use Seatplus\Eveapi\Jobs\Wallet\CorporationWalletTransactionByDivisionJob;
use Seatplus\Eveapi\Jobs\Wallet\WalletTransactionBase;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;
use Seatplus\Eveapi\Models\Wallet\WalletTransaction;

beforeEach(fn () => Queue::fake());

it('only resolves types for its own transactions, not another owner', function () {
    $characterId = testCharacter()->character_id;

    // An unresolved-type transaction belonging to a DIFFERENT character. Before the scope fix
    // the follow-up scan was global and would resolve this; now it must be ignored.
    WalletTransaction::factory()->create([
        'wallet_transactionable_id' => 999999,
        'wallet_transactionable_type' => CharacterInfo::class,
        'type_id' => 8888,
    ]);

    $esi = Mockery::mock(EsiClient::class);
    mockEsiTransport($esi, makeEsiResult([])); // this character has no transactions

    new CharacterWalletTransactionJob($characterId)->executeJob($esi);

    Queue::assertNotPushed(ResolveUniverseTypeByIdJob::class);
});

it('imports transactions that are newer than the stored ones', function () {
    $characterId = testCharacter()->character_id;
    storeWalletTransaction(100, $characterId);

    $fromIds = runWalletTransactionJob(new CharacterWalletTransactionJob($characterId), [[102, 101, 100]]);

    expect($fromIds)->toBe([null])
        ->and(WalletTransaction::pluck('transaction_id')->sort()->values()->all())->toBe([100, 101, 102]);
});

it('pages backwards from the smallest id until a page is empty', function () {
    $fromIds = runWalletTransactionJob(
        new CharacterWalletTransactionJob(testCharacter()->character_id),
        [[105, 107], [103, 104], []],
    );

    expect($fromIds)->toBe([null, 105, 103])
        ->and(WalletTransaction::count())->toBe(4);
});

it('stores a page with new and known ids and stops there', function () {
    $characterId = testCharacter()->character_id;
    storeWalletTransaction(100, $characterId);

    $fromIds = runWalletTransactionJob(
        new CharacterWalletTransactionJob($characterId),
        [[104, 103], [102, 101, 100], [99]],
    );

    expect($fromIds)->toBe([null, 103])
        ->and(WalletTransaction::pluck('transaction_id')->sort()->values()->all())->toBe([100, 101, 102, 103, 104]);
});

it('stores nothing when a later page fails', function () {
    $page = makeEsiRawResponse(makeEsiResult([
        (object) WalletTransaction::factory()->make(['transaction_id' => 100])->toArray(),
    ]));

    $esi = Mockery::mock(EsiClient::class);
    $esi->shouldReceive('withToken')->andReturnSelf();
    $esi->shouldReceive('assertScope')->andReturnNull();
    $esi->shouldReceive('invoke')->once()->ordered()->andReturn($page);
    $esi->shouldReceive('invoke')->once()->ordered()->andThrow(new RuntimeException('page 2 failed'));

    expect(fn () => new CharacterWalletTransactionJob(testCharacter()->character_id)->executeJob($esi))
        ->toThrow(RuntimeException::class, 'page 2 failed')
        ->and(WalletTransaction::count())->toBe(0);
});

it('stops when a page repeats the previous one', function () {
    $fromIds = runWalletTransactionJob(
        new CharacterWalletTransactionJob(testCharacter()->character_id),
        [[102, 101], [102, 101], [100]],
    );

    expect($fromIds)->toBe([null, 101])
        ->and(WalletTransaction::count())->toBe(2);
});

it('ignores known ids of another wallet', function (int $ownerOffset, string $ownerType, ?int $division) {
    updateRefreshTokenScopes(testCharacter()->refreshToken, ['esi-wallet.read_corporation_wallets.v1'])->save();
    updateCharacterRoles(['Director']);
    $corporationId = testCharacter()->corporation->corporation_id;
    storeWalletTransaction(102, $corporationId + $ownerOffset, $ownerType, $division);

    $fromIds = runWalletTransactionJob(
        new CorporationWalletTransactionByDivisionJob($corporationId, 1),
        [[102, 101], [100], []],
    );

    expect($fromIds)->toBe([null, 101, 100])
        ->and(WalletTransaction::where('division', 1)->count())->toBe(3);
})->with([
    'another division' => [0, CorporationInfo::class, 2],
    'another owner' => [1, CorporationInfo::class, 1],
    'another type' => [0, CharacterInfo::class, 1],
]);

it('stops at known ids of the same division', function () {
    updateRefreshTokenScopes(testCharacter()->refreshToken, ['esi-wallet.read_corporation_wallets.v1'])->save();
    updateCharacterRoles(['Director']);
    $corporationId = testCharacter()->corporation->corporation_id;
    storeWalletTransaction(101, $corporationId, CorporationInfo::class, 1);

    $fromIds = runWalletTransactionJob(
        new CorporationWalletTransactionByDivisionJob($corporationId, 1),
        [[102, 101], [100]],
    );

    expect($fromIds)->toBe([null])
        ->and(WalletTransaction::count())->toBe(2);
});

it('stores more transactions than one statement can bind', function () {
    runWalletTransactionJob(
        new CharacterWalletTransactionJob(testCharacter()->character_id),
        [range(1, 4370), []],
    );

    expect(WalletTransaction::count())->toBe(4370);
});

it('keeps from_id as PHP_INT_MAX when no latest transaction exists', function () {
    $esi = Mockery::mock(EsiClient::class);
    mockEsiTransport($esi, makeEsiResult([]));

    $job = new CharacterWalletTransactionJob(testCharacter()->character_id);
    $job->executeJob($esi);

    $property = new ReflectionClass($job)->getProperty('fromId');

    expect($property->getValue($job))->toBe(PHP_INT_MAX);
});

it('breaks when transaction_id is equal to the from_id', function () {
    $characterId = testCharacter()->character_id;

    WalletTransaction::factory()->create([
        'wallet_transactionable_id' => $characterId,
        'transaction_id' => 100,
    ]);

    $transactionData = [CharactersCharacterIdWalletTransactionsGetItem::from((object) [
        'transaction_id' => 100,
        'client_id' => 12345,
        'date' => '2021-01-01T00:00:00Z',
        'is_buy' => true,
        'is_personal' => true,
        'journal_ref_id' => 12345,
        'location_id' => 12345,
        'quantity' => 1,
        'type_id' => 12345,
        'unit_price' => 12345,
    ])];

    $esi = Mockery::mock(EsiClient::class);
    mockEsiTransport($esi, makeEsiResult($transactionData));

    $job = new CharacterWalletTransactionJob($characterId);
    $job->executeJob($esi);

    $property = new ReflectionClass($job)->getProperty('fromId');

    expect($property->getValue($job))->not()->toBe(100);
});

it('returns early when result is cached', function () {
    $esi = Mockery::mock(EsiClient::class);
    mockEsiTransport($esi, makeEsiResult([], isCachedLoad: true));

    $job = new CharacterWalletTransactionJob(testCharacter()->character_id);
    $job->executeJob($esi);

    expect(WalletTransaction::count())->toBe(0);
});

it('runs its write outside the whole-job transaction', function () {
    $job = new CharacterWalletTransactionJob(12345);

    expect((fn () => $this->wrapExecuteJobInTransaction())->call($job))->toBeFalse();
});

function storeWalletTransaction(int $transactionId, int $ownerId, string $ownerType = CharacterInfo::class, ?int $division = null): void
{
    WalletTransaction::factory()->create([
        'transaction_id' => $transactionId,
        'wallet_transactionable_id' => $ownerId,
        'wallet_transactionable_type' => $ownerType,
        'division' => $division,
    ]);
}

/**
 * @param  array<int, array<int, int>>  $pages  transaction ids per ESI page
 * @return array<int, int|null> the requested from_ids
 */
function runWalletTransactionJob(WalletTransactionBase $job, array $pages): array
{
    $fromIds = [];

    $esi = Mockery::mock(EsiClient::class);
    $esi->shouldReceive('withToken')->andReturnSelf();
    $esi->shouldReceive('assertScope')->andReturnNull();
    $esi->shouldReceive('invoke')->andReturnUsing(function (string $method, string $uri, array $path, array $query) use (&$fromIds, $pages) {
        $page = $pages[count($fromIds)] ?? [];
        $fromIds[] = $query['from_id'];

        return makeEsiRawResponse(makeEsiResult(array_map(fn (int $id) => (object) [
            'transaction_id' => $id,
            'client_id' => 12345,
            'date' => '2021-01-01T00:00:00Z',
            'is_buy' => true,
            'is_personal' => true,
            'journal_ref_id' => 12345,
            'location_id' => 12345,
            'quantity' => 1,
            'type_id' => 12345,
            'unit_price' => 12345,
        ], $page)));
    });

    $job->executeJob($esi);

    return $fromIds;
}
