<?php

use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Seatplus\EsiClient\DataTransferObjects\EsiResponse;
use Seatplus\EsiClient\EsiClient;
use Seatplus\EsiClient\Exceptions\EsiErrorLimitedException;
use Seatplus\EsiClient\Exceptions\EsiRateLimitedException;
use Seatplus\EsiClient\Exceptions\EsiTransportException;
use Seatplus\EsiClient\Exceptions\RequestFailedException;
use Seatplus\EsiSchema\Contracts\ScopeAccessDeniedException;
use Seatplus\Eveapi\Exceptions\InvalidRefreshTokenException;
use Seatplus\Eveapi\Jobs\Middleware\EsiProactiveRateLimitMiddleware;
use Seatplus\Eveapi\Jobs\Universe\ResolveUniverseStructureByIdJob;
use Seatplus\Eveapi\Models\Assets\Asset;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\LocationRefreshToken;
use Seatplus\Eveapi\Models\Universe\Location;
use Seatplus\Eveapi\Models\Universe\Structure;
use Seatplus\Eveapi\Services\Esi\AccessTokenProvider;
use Seatplus\Eveapi\Services\ResolveLocation\ResolveLocationService;

const LOOKED_UP_STRUCTURE_ID = 1_000_000_000_123;

beforeEach(function () {
    clearTestRedis();
    Event::fake();
    // Only this job runs for real, with its middleware.
    Queue::fake()->except(ResolveUniverseStructureByIdJob::class);
    mockTokenService();

    $this->pilot_a = $this->test_character;
    updateRefreshTokenScopes($this->pilot_a->refreshToken, ['esi-universe.read_structures.v1'])->save();
    // The asset makes pilot A the first choice.
    Asset::factory()->create([
        'location_id' => LOOKED_UP_STRUCTURE_ID,
        'assetable_id' => $this->pilot_a->character_id,
        'assetable_type' => CharacterInfo::class,
    ]);
});

afterEach(fn () => clearTestRedis());

function answerStructureLookups(mixed ...$answers): void
{
    $esi = Mockery::mock(EsiClient::class);
    $esi->shouldReceive('withToken')->andReturnSelf();
    $esi->shouldReceive('assertScope')->andReturnNull();
    $esi->shouldReceive('invoke')->times(count($answers))->andReturnUsing(function () use (&$answers) {
        $answer = array_shift($answers);

        return $answer instanceof Throwable ? throw $answer : makeEsiRawResponse($answer);
    });

    app()->instance(EsiClient::class, $esi);
}

function failedStructureLookup(int $status): RequestFailedException
{
    $exception = RequestException::create(new Request('GET', '/'), new Response($status));

    return new RequestFailedException($exception, new EsiResponse('{"error":"no"}', [], 'now', $status));
}

function structureAnswer(string $name): object
{
    return (object) ['name' => $name, 'owner_id' => 1, 'solar_system_id' => 2, 'type_id' => 3];
}

function resolveLookedUpStructure(): void
{
    ResolveLocationService::make()->handle(LOOKED_UP_STRUCTURE_ID);
}

function structureLookupRecord(CharacterInfo $character): ?LocationRefreshToken
{
    return LocationRefreshToken::query()
        ->where('location_id', LOOKED_UP_STRUCTURE_ID)
        ->firstWhere('character_id', $character->character_id);
}

it('logs a failed lookup', function () {
    Exceptions::fake();
    answerStructureLookups(failedStructureLookup(500));

    resolveLookedUpStructure();

    Exceptions::assertReported(RequestFailedException::class);
});

it('asks another pilot after ESI refused the first one', function (int $status) {
    $pilotB = CharacterInfo::factory()->create();
    updateRefreshTokenScopes($pilotB->refreshToken, ['esi-universe.read_structures.v1'])->save();

    answerStructureLookups(failedStructureLookup($status), structureAnswer('Pilot B can dock'));

    resolveLookedUpStructure();

    expect(structureLookupRecord($this->pilot_a))->resolved->toBeFalse()->attempts->toBe(1)
        ->and(structureLookupRecord($pilotB))->toBeNull()
        ->and(Structure::count())->toBe(0);

    resolveLookedUpStructure();

    expect(structureLookupRecord($pilotB))->resolved->toBeTrue()->attempts->toBe(0)
        ->and(Location::find(LOOKED_UP_STRUCTURE_ID)->locatable)->toBeInstanceOf(Structure::class)->name->toBe('Pilot B can dock');
})->with([403, 404]);

it('records a successful lookup and updates an old structure', function () {
    Structure::factory()->create([
        'structure_id' => LOOKED_UP_STRUCTURE_ID,
        'name' => 'Old name',
        'updated_at' => now()->subDays(8),
    ]);
    Location::factory()->create([
        'location_id' => LOOKED_UP_STRUCTURE_ID,
        'locatable_id' => LOOKED_UP_STRUCTURE_ID,
        'locatable_type' => Structure::class,
    ]);
    answerStructureLookups(structureAnswer('New name'));

    resolveLookedUpStructure();
    // The structure is fresh now, so this run asks nobody.
    resolveLookedUpStructure();

    expect(structureLookupRecord($this->pilot_a))->resolved->toBeTrue()->attempts->toBe(0)
        ->and(Structure::sole()->name)->toBe('New name');
});

it('does not take an old structure for a successful lookup', function () {
    Structure::factory()->create(['structure_id' => LOOKED_UP_STRUCTURE_ID, 'updated_at' => now()->subDays(8)]);
    Location::factory()->create([
        'location_id' => LOOKED_UP_STRUCTURE_ID,
        'locatable_id' => LOOKED_UP_STRUCTURE_ID,
        'locatable_type' => Structure::class,
    ]);
    answerStructureLookups(failedStructureLookup(403));

    resolveLookedUpStructure();

    expect(structureLookupRecord($this->pilot_a))->resolved->toBeFalse()->attempts->toBe(1);
});

it('takes a cached response for a successful lookup', function () {
    answerStructureLookups(makeEsiResult(structureAnswer('Cached'), isCachedLoad: true));

    resolveLookedUpStructure();

    expect(structureLookupRecord($this->pilot_a))->resolved->toBeTrue()
        ->and(Structure::count())->toBe(0);
});

it('revokes an earlier success once ESI refuses the pilot', function () {
    LocationRefreshToken::create([
        'location_id' => LOOKED_UP_STRUCTURE_ID,
        'character_id' => $this->pilot_a->character_id,
        'resolved' => true,
    ]);
    answerStructureLookups(failedStructureLookup(403));

    resolveLookedUpStructure();

    expect(structureLookupRecord($this->pilot_a))->resolved->toBeFalse()->attempts->toBe(1);
});

it('does not use up an attempt for a temporary problem', function (Throwable $problem) {
    LocationRefreshToken::create([
        'location_id' => LOOKED_UP_STRUCTURE_ID,
        'character_id' => $this->pilot_a->character_id,
        'resolved' => false,
        'attempts' => 4,
    ]);
    answerStructureLookups($problem, structureAnswer('Back again'));

    resolveLookedUpStructure();

    expect(structureLookupRecord($this->pilot_a))->resolved->toBeFalse()->attempts->toBe(4);

    resolveLookedUpStructure();

    expect(structureLookupRecord($this->pilot_a))->resolved->toBeTrue()->attempts->toBe(0);
})->with([
    'rate limit' => fn () => new EsiRateLimitedException(60),
    'error limit' => fn () => new EsiErrorLimitedException(60),
    'ESI down' => fn () => failedStructureLookup(503),
    'no connection' => fn () => new EsiTransportException('timeout'),
    'lock timeout' => fn () => new LockTimeoutException,
    'rejected client credentials' => fn () => failedStructureLookup(401),
]);

it('records nothing if a rate limit holds the lookup back', function () {
    EsiProactiveRateLimitMiddleware::recordErrorLimitResponse(1, 60);
    answerStructureLookups();

    resolveLookedUpStructure();

    expect(LocationRefreshToken::count())->toBe(0);
});

it('records a failure if the token of the pilot is unusable', function (Throwable $exception) {
    answerStructureLookups();
    $this->mock(AccessTokenProvider::class)->shouldReceive('get')->andThrow($exception);

    resolveLookedUpStructure();

    expect(structureLookupRecord($this->pilot_a))->resolved->toBeFalse()->attempts->toBe(1);
})->with([
    'revoked' => fn () => new InvalidRefreshTokenException('revoked'),
    'scope missing in the token' => fn () => new ScopeAccessDeniedException('esi-universe.read_structures.v1'),
]);

it('skips a failed pilot whose token was deleted', function () {
    $deletedPilot = CharacterInfo::factory()->create();
    foreach ([$deletedPilot, $this->pilot_a] as $minutes => $pilot) {
        LocationRefreshToken::create([
            'location_id' => LOOKED_UP_STRUCTURE_ID,
            'character_id' => $pilot->character_id,
            'attempts' => 1,
            'updated_at' => now()->subHour()->addMinutes($minutes),
        ]);
    }
    $deletedPilot->refreshToken->delete();
    answerStructureLookups(structureAnswer('Found'));

    resolveLookedUpStructure();

    expect(structureLookupRecord($this->pilot_a))->resolved->toBeTrue();
});

it('records a success for a pilot without a character record', function () {
    $refreshToken = $this->pilot_a->refreshToken;
    Asset::query()->delete();
    $this->pilot_a->delete();
    answerStructureLookups(structureAnswer('Found'));

    ResolveLocationService::make($refreshToken->withoutRelations())->handle(LOOKED_UP_STRUCTURE_ID);

    expect(structureLookupRecord($this->pilot_a))->resolved->toBeTrue()->attempts->toBe(0);
});
