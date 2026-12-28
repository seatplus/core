<?php

use Illuminate\Bus\UniqueLock;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Mockery\MockInterface;
use Seatplus\EsiClient\EsiClient;
use Seatplus\EsiClient\Exceptions\EsiRateLimitedException;
use Seatplus\Eveapi\Exceptions\InvalidRefreshTokenException;
use Seatplus\Eveapi\Jobs\Character\CharacterAffiliationJob;
use Seatplus\Eveapi\Jobs\Character\CharacterInfoJob;
use Seatplus\Eveapi\Jobs\Hydrate\Maintenance\EnrichAssetTypeGroupCategoryJob;
use Seatplus\Eveapi\Jobs\Hydrate\Maintenance\GetMissingConstellations;
use Seatplus\Eveapi\Jobs\Hydrate\Maintenance\GetMissingRegions;
use Seatplus\Eveapi\Jobs\Seatplus\Batch\CharacterBatchJob;
use Seatplus\Eveapi\Jobs\Wallet\CorporationWalletJournalJob;
use Seatplus\Eveapi\Models\BatchUpdate;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\RefreshToken;
use Seatplus\Eveapi\Tests\Unit\Jobs\Support\ThrowingEsiJob;

beforeEach(function () {
    clearTestRedis();
    useRedisQueue();
    Exceptions::fake();

    $this->mock(EsiClient::class, function (MockInterface $esi) {
        $esi->shouldReceive('withToken')->andReturnSelf();
        $esi->shouldReceive('assertScope')->andReturnNull();
        $esi->shouldReceive('invoke')->andReturnUsing(fn (string $method, string $path, array $pathValues = [], array $queryParams = [], array $requestBody = []) => makeEsiRawResponse(match ($path) {
            '/characters/affiliation' => array_map(fn (int $id) => (object) ['character_id' => $id, 'corporation_id' => 98000001], $requestBody),
            default => (object) [
                'name' => 'Test', 'corporation_id' => 98000001, 'birthday' => '2015-03-24T11:37:00Z',
                'gender' => 'male', 'race_id' => 1, 'bloodline_id' => 1,
            ],
        }));
    });
});

function workDefaultQueue(): void
{
    while (Queue::connection('redis')->size('default') > 0) {
        workOnce();
    }
}

function unfinishedBatches(): int
{
    return DB::table('job_batches')->whereNull('finished_at')->count();
}

it('finishes a batch while the same job of another caller waits in the queue', function () {
    $characterId = testCharacter()->character_id;
    CharacterAffiliationJob::dispatch($characterId)->onQueue('high');

    new CharacterBatchJob($characterId, batchJobs: [[new CharacterInfoJob($characterId), new CharacterAffiliationJob($characterId)]])->handle();
    workDefaultQueue();

    expect(BatchUpdate::sole()->finished_at)->not->toBeNull()
        ->and(Queue::connection('redis')->size('high'))->toBeGreaterThan(0);
});

it('finishes the batches of several new characters that run at the same time', function () {
    $tokens = Event::fakeFor(fn () => RefreshToken::factory()->count(3)->scopes([])->create());

    foreach ($tokens as $token) {
        new CharacterBatchJob($token->character_id, batchJobs: [
            [new CharacterInfoJob($token->character_id), new CharacterAffiliationJob($token->character_id)],
        ])->handle();
    }
    workDefaultQueue();

    expect(CharacterInfo::query()->whereKey($tokens->modelKeys())->count())->toBe(3)
        ->and(BatchUpdate::query()->whereNotNull('finished_at')->count())->toBe(3);
});

it('finishes a batch while the wallet journal job of another caller waits in the queue', function () {
    CorporationWalletJournalJob::dispatch(98000001)->onQueue('high');

    Bus::batch([[new CharacterAffiliationJob(1), new CorporationWalletJournalJob(98000001)]])->onQueue('default')->dispatch();
    workDefaultQueue();

    expect(unfinishedBatches())->toBe(0);
});

it('finishes a batch whose chain ends with a hydrate job', function (array $chain) {
    Bus::batch([$chain])->onQueue('default')->dispatch();
    workDefaultQueue();

    expect(unfinishedBatches())->toBe(0);
})->with([
    'assets of a character' => [fn () => [new CharacterAffiliationJob(1), new EnrichAssetTypeGroupCategoryJob(1)]],
    'maintenance' => [fn () => [new GetMissingConstellations, new GetMissingRegions]],
]);

it('updates the affiliations of characters that are dispatched shortly after one another', function () {
    CharacterAffiliationJob::dispatch(1);
    CharacterAffiliationJob::dispatch([2, 3]);
    CharacterAffiliationJob::dispatch([3, 2]);
    CharacterAffiliationJob::dispatch(1);

    expect(Queue::connection('redis')->size('default'))->toBe(2);
});

it('keeps the unique id of many characters short', function () {
    expect(strlen(new CharacterAffiliationJob(range(2_100_000_000, 2_100_000_999))->uniqueId()))->toBeLessThan(100);
});

it('releases the lock of a batched job once it has ended', function (?Throwable $throwable, bool $isFree) {
    ThrowingEsiJob::$throwable = $throwable;
    // Only the second job of a chain takes a lock.
    $batch = Bus::batch([[new CharacterAffiliationJob(1), new ThrowingEsiJob]])->onQueue('default')->allowFailures()->dispatch();
    workOnce();
    $sameJob = new ThrowingEsiJob()->withBatchId($batch->id);
    $lock = new UniqueLock(Cache::store());
    expect($lock->acquire($sameJob))->toBeFalse();

    workOnce();

    expect($lock->acquire($sameJob))->toBe($isFree);
})->with([
    'success' => [null, true],
    'failure' => [fn () => new InvalidRefreshTokenException('invalid'), true],
    'release' => [fn () => new EsiRateLimitedException(60), false],
]);
