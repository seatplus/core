<?php

use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Psr\Http\Message\RequestInterface;
use Seatplus\EsiClient\EsiClient;
use Seatplus\Eveapi\Jobs\Assets\CharacterAssetJob;
use Seatplus\Eveapi\Jobs\Character\CharacterAffiliationJob;
use Seatplus\Eveapi\Jobs\Contacts\CharacterContactJob;
use Seatplus\Eveapi\Jobs\Contracts\CharacterContractItemsJob;
use Seatplus\Eveapi\Jobs\Contracts\CharacterContractsJob;
use Seatplus\Eveapi\Jobs\Corporation\CorporationInfoJob;
use Seatplus\Eveapi\Jobs\EsiJob;
use Seatplus\Eveapi\Jobs\Mail\MailBodyJob;
use Seatplus\Eveapi\Jobs\Wallet\CharacterWalletJournalJob;
use Seatplus\Eveapi\Jobs\Wallet\CharacterWalletTransactionJob;
use Seatplus\Eveapi\Jobs\Wallet\CorporationBalanceJob;
use Seatplus\Eveapi\Jobs\Wallet\CorporationWalletJournalByDivisionJob;
use Seatplus\Eveapi\Jobs\Wallet\CorporationWalletTransactionByDivisionJob;
use Seatplus\Eveapi\Models\Assets\Asset;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Character\CharacterRole;
use Seatplus\Eveapi\Models\Contacts\Contact;
use Seatplus\Eveapi\Models\Contracts\Contract;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;
use Seatplus\Eveapi\Models\Mail\Mail;
use Seatplus\Eveapi\Models\RefreshToken;
use Seatplus\Eveapi\Models\Wallet\WalletJournal;
use Seatplus\Eveapi\Models\Wallet\WalletTransaction;
use Seatplus\Eveapi\Services\Jobs\CacheCharacterAffiliationIdsService;
use Seatplus\Eveapi\Tests\Support\FakeEsi;

beforeEach(function () {
    clearTestRedis();
    FakeEsi::start();
});

afterEach(fn () => FakeEsi::stop());

class CorporationReader extends EsiJob
{
    public static ?bool $wasCached = null;

    public function __construct(public string $ending = 'none') {}

    public function executeJob(EsiClient $esi): void
    {
        if ($this->ending === 'dispatches another job') {
            CorporationReader::dispatchSync();
        }

        self::$wasCached = readCorporation($esi)->isCachedLoad;

        match ($this->ending) {
            'release' => $this->release(),
            'fail' => $this->fail(new Exception('gives up')),
            'exception' => throw new Exception('breaks'),
            default => null,
        };
    }

    public function tags(): array
    {
        return ['corporation reader', $this->ending];
    }
}

function runEsiJob(EsiJob $job): void
{
    app()->call($job->handle(...));
}

function readCorporation(EsiClient $esi): object
{
    return $esi->invoke(method: 'get', path: '/corporations/{corporation_id}/', pathValues: ['corporation_id' => 98000001]);
}

function esiCorporation(string $name = 'From ESI'): array
{
    return ['name' => $name, 'ticker' => 'ESI', 'member_count' => 1, 'ceo_id' => 1, 'creator_id' => 1, 'tax_rates' => ['isk' => 10, 'loyalty_point' => 0]];
}

function esiAsset(int $itemId): array
{
    return ['item_id' => $itemId, 'is_singleton' => false, 'location_flag' => 'Hangar', 'location_id' => 60000001, 'location_type' => 'station', 'quantity' => 1, 'type_id' => 34];
}

function esiContract(int $contractId): array
{
    return [
        'contract_id' => $contractId, 'acceptor_id' => 0, 'assignee_id' => 0, 'availability' => 'personal',
        'date_expired' => '2021-01-08T00:00:00Z', 'date_issued' => '2021-01-01T00:00:00Z', 'for_corporation' => false,
        'issuer_corporation_id' => 1000001, 'issuer_id' => 123, 'status' => 'outstanding', 'type' => 'item_exchange', 'volume' => 1.0,
    ];
}

function esiContact(int $contactId): array
{
    return ['contact_id' => $contactId, 'contact_type' => 'character', 'standing' => 5.0];
}

function esiJournalEntry(int $id): array
{
    return ['id' => $id, 'date' => '2021-01-01T00:00:00Z', 'description' => 'entry', 'ref_type' => 'player_trading'];
}

function esiTransaction(int $id): array
{
    return [
        'transaction_id' => $id, 'client_id' => 1, 'date' => '2021-01-01T00:00:00Z', 'is_buy' => true, 'is_personal' => true,
        'journal_ref_id' => $id, 'location_id' => 60000001, 'quantity' => 1, 'type_id' => 34, 'unit_price' => 1.0,
    ];
}

it('imports a corporation that somebody looked at before', function () {
    FakeEsi::answerWith(fn () => FakeEsi::json(esiCorporation(), ['Cache-Control' => 'public, max-age=3600']));

    expect(readCorporation(resolve(EsiClient::class))->isCachedLoad)->toBeFalse();
    runEsiJob(new CorporationInfoJob(98000001));

    expect(CorporationInfo::find(98000001)?->name)->toBe('From ESI')
        ->and(readCorporation(resolve(EsiClient::class))->isCachedLoad)->toBeTrue()
        ->and(FakeEsi::$requests)->toBe(2);
});

it('writes nothing when ESI has nothing new', function (array $headers, ?Response $secondAnswer) {
    FakeEsi::answerWith(fn () => FakeEsi::json(esiCorporation(), $headers));
    runEsiJob(new CorporationInfoJob(98000001));
    CorporationInfo::whereKey(98000001)->update(['name' => 'Untouched']);

    if ($secondAnswer) {
        FakeEsi::answerWith(fn () => $secondAnswer);
    }
    runEsiJob(new CorporationInfoJob(98000001));

    expect(CorporationInfo::find(98000001)->name)->toBe('Untouched');
})->with([
    'the answer is still fresh' => [['Cache-Control' => 'public, max-age=3600'], null],
    'not modified' => [[], null],
    'ESI is down and allows the old answer' => [['Cache-Control' => 'public, stale-if-error=900'], new Response(503)],
]);

it('imports a changed answer', function () {
    FakeEsi::answerWith(fn () => FakeEsi::json(esiCorporation()));
    runEsiJob(new CorporationInfoJob(98000001));

    FakeEsi::answerWith(fn () => FakeEsi::json(esiCorporation('Renamed')));
    runEsiJob(new CorporationInfoJob(98000001));

    expect(CorporationInfo::find(98000001)->name)->toBe('Renamed');
});

it('writes all pages when the first attempt fails on the second page', function () {
    useRedisQueue();
    Exceptions::fake();
    $character = testCharacter();
    $secondPageIsBroken = true;
    FakeEsi::answerWith(function (RequestInterface $request) use (&$secondPageIsBroken) {
        $isSecondPage = str_contains($request->getUri()->getQuery(), 'page=2');

        // @phpstan-ignore booleanAnd.rightAlwaysTrue (changed by reference)
        return $isSecondPage && $secondPageIsBroken
            ? new Response(400, [], '{"error":"broken"}')
            : FakeEsi::json([esiAsset($isSecondPage ? 2 : 1)], ['X-Pages' => '2']);
    });
    CharacterAssetJob::dispatch($character->character_id);

    workOnce();
    expect(Asset::count())->toBe(0);

    $secondPageIsBroken = false;
    $this->travel(2)->minutes();
    workOnce();

    expect(Asset::pluck('item_id')->sort()->values()->all())->toBe([1, 2]);
});

it('keeps nothing of a job that did not finish', function (string $ending) {
    useRedisQueue();
    Exceptions::fake();
    FakeEsi::answerWith(fn () => FakeEsi::json(esiCorporation()));

    CorporationReader::dispatch($ending);
    workOnce();
    expect(CorporationReader::$wasCached)->toBeFalse()
        ->and(FakeEsi::cachedFiles())->toBe('');

    Redis::del('queues:default', 'queues:default:delayed', 'queues:default:reserved');
    FakeEsi::answerWith(fn () => new Response(200, [], '{}'));
    CorporationReader::dispatch();
    workOnce();

    expect(FakeEsi::cachedFiles())->toBe('');
})->with(['release', 'fail', 'exception']);

it('keeps the answer of a queued job but not that of a job it runs synchronously', function () {
    useRedisQueue();
    FakeEsi::answerWith(fn () => FakeEsi::json(esiCorporation()));

    CorporationReader::dispatchSync();
    expect(FakeEsi::cachedFiles())->toBe('');

    CorporationReader::dispatch('dispatches another job');
    workOnce();

    // The outer job asks after the inner one, so a leak would show as a cached answer.
    expect(CorporationReader::$wasCached)->toBeFalse()
        ->and(FakeEsi::cachedFiles())->toContain('From ESI');
});

it('stores neither the access token nor the limits', function () {
    $characterId = testCharacter()->character_id;
    FakeEsi::answerWith(fn () => FakeEsi::json([esiAsset(1)], [
        'X-Ratelimit-Remaining' => '3',
        'X-Esi-Error-Limit-Remain' => '1',
        'X-Esi-Error-Limit-Reset' => '30',
        'Cache-Control' => 'private, max-age=3600',
    ]));

    runEsiJob(new CharacterAssetJob($characterId));

    expect(FakeEsi::cachedFiles())
        ->toContain('item_id')
        ->not->toContain('Authorization')
        ->not->toContain(explode('.', FakeEsi::accessToken($characterId))[1])
        ->and(Redis::get('esi_errorlimit:global'))->not->toBeNull();

    Redis::del('esi_errorlimit:global');
    runEsiJob(new CharacterAssetJob($characterId));

    expect(FakeEsi::$requests)->toBe(1)
        ->and(Redis::get('esi_errorlimit:global'))->toBeNull();
});

it('imports a new first page when the second one is unchanged', function (string $job, string $model, string $key, string $row, array $expected) {
    $characterId = testCharacter()->character_id;
    FakeEsi::answerPages([[$row(10)], [$row(1)]]);
    runEsiJob(new $job($characterId));
    expect($model::count())->toBe(2);

    FakeEsi::answerPages([[$row(11)], [$row(1)]]);
    runEsiJob(new $job($characterId));

    expect($model::pluck($key)->sort()->values()->all())->toBe($expected);

    // Shows that a later run without changes skips the write.
    DB::enableQueryLog();
    runEsiJob(new $job($characterId));
    expect(collect(DB::getQueryLog())->pluck('query')->filter(fn (string $query) => preg_match('/^(insert|update|delete)/', $query)))->toBeEmpty();
})->with([
    'assets' => [CharacterAssetJob::class, Asset::class, 'item_id', 'esiAsset', [1, 11]],
    'contracts' => [CharacterContractsJob::class, Contract::class, 'contract_id', 'esiContract', [1, 10, 11]],
    'contacts' => [CharacterContactJob::class, Contact::class, 'contact_id', 'esiContact', [1, 11]],
    'journal' => [CharacterWalletJournalJob::class, WalletJournal::class, 'id', 'esiJournalEntry', [1, 10, 11]],
]);

it('imports new transactions when the page behind them is unchanged', function () {
    $transactions = [[10], [1], []];
    FakeEsi::answerWith(function (RequestInterface $request) use (&$transactions) {
        parse_str($request->getUri()->getQuery(), $query);
        $page = match ((int) ($query['from_id'] ?? 0)) {
            0 => 0,
            10 => 1,
            default => 2,
        };

        return FakeEsi::json(array_map(esiTransaction(...), $transactions[$page]));
    });
    $characterId = testCharacter()->character_id;
    runEsiJob(new CharacterWalletTransactionJob($characterId));

    WalletTransaction::where('transaction_id', 10)->delete();
    $transactions = [[11, 10], [1], []];
    runEsiJob(new CharacterWalletTransactionJob($characterId));

    expect(WalletTransaction::pluck('transaction_id')->sort()->values()->all())->toBe([1, 10, 11]);
});

it('brings back an asset that the old answer of its previous owner took away', function () {
    $seller = testCharacter()->character_id;
    $buyer = CharacterInfo::factory()->create()->character_id;
    $assets = [$seller => [esiAsset(1), esiAsset(2)], $buyer => [esiAsset(2), esiAsset(3)]];
    FakeEsi::answerWith(function (RequestInterface $request) use (&$assets) {
        return FakeEsi::json($assets[(int) explode('/', $request->getUri()->getPath())[2]]);
    });

    runEsiJob(new CharacterAssetJob($buyer));
    runEsiJob(new CharacterAssetJob($seller));
    $assets[$seller] = [esiAsset(1)];
    runEsiJob(new CharacterAssetJob($seller));
    expect(Asset::whereKey(2)->exists())->toBeFalse();

    runEsiJob(new CharacterAssetJob($buyer));

    expect(Asset::whereKey(2)->value('assetable_id'))->toBe($buyer);
});

it('asks again for missing contract items and attaches the character later', function () {
    $characterId = RefreshToken::factory()->create()->character_id;
    FakeEsi::answerWith(fn () => FakeEsi::json([esiContract(1)]));
    runEsiJob(new CharacterContractsJob($characterId));
    Queue::assertPushedTimes(CharacterContractItemsJob::class, 1);

    // The faked queue never releases the lock of a unique job.
    Cache::flushLocks();
    CharacterInfo::factory()->make(['character_id' => $characterId])->saveQuietly();
    runEsiJob(new CharacterContractsJob($characterId));

    Queue::assertPushedTimes(CharacterContractItemsJob::class, 2);
    expect(CharacterInfo::find($characterId)->contracts()->count())->toBe(1);
});

it('updates the wallet divisions although the balance is unchanged', function () {
    updateRefreshTokenScopes(testCharacter()->refreshToken, [head(config('eveapi.scopes.corporation.wallet'))])->save();
    CharacterRole::updateOrCreate(['character_id' => testCharacter()->character_id], ['roles' => ['Accountant']]);
    FakeEsi::answerWith(fn () => FakeEsi::json([['division' => 1, 'balance' => 5.0]]));

    runEsiJob(new CorporationBalanceJob(testCharacter()->corporation_id));
    // The faked queue never releases the lock of a unique job.
    Cache::flushLocks();
    runEsiJob(new CorporationBalanceJob(testCharacter()->corporation_id));

    Queue::assertPushedTimes(CorporationWalletJournalByDivisionJob::class, 2);
    Queue::assertPushedTimes(CorporationWalletTransactionByDivisionJob::class, 2);
});

it('looks up the affiliations of unchanged contacts', function () {
    FakeEsi::answerWith(fn () => FakeEsi::json([esiContact(1001)]));
    runEsiJob(new CharacterContactJob(testCharacter()->character_id));
    CacheCharacterAffiliationIdsService::make()->retrieve();

    runEsiJob(new CharacterContactJob(testCharacter()->character_id));

    expect(CacheCharacterAffiliationIdsService::make()->retrieve()->all())->toBe([1001]);
});

it('stores a mail body that arrived before its mail was committed', function () {
    FakeEsi::answerWith(fn () => FakeEsi::json(['body' => 'Fly safe']));
    runEsiJob(new MailBodyJob(testCharacter()->character_id, 7));
    Mail::factory()->create(['id' => 7, 'body' => null]);

    runEsiJob(new MailBodyJob(testCharacter()->character_id, 7));

    expect(Mail::find(7)->body)->toBe('Fly safe');

    Mail::whereKey(7)->update(['body' => 'Untouched']);
    runEsiJob(new MailBodyJob(testCharacter()->character_id, 7));

    expect(Mail::find(7)->body)->toBe('Untouched');
});

it('never answers a POST from the cache', function () {
    FakeEsi::answerWith(fn () => FakeEsi::json([], ['Cache-Control' => 'public, max-age=3600']));
    $job = new CharacterAffiliationJob(testCharacter()->character_id);

    runEsiJob($job);
    runEsiJob($job);

    expect(FakeEsi::$requests)->toBe(2)
        ->and(FakeEsi::cachedFiles())->toBe('');
});
