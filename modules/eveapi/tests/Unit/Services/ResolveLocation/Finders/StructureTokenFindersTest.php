<?php

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Event;
use Seatplus\Eveapi\Models\Assets\Asset;
use Seatplus\Eveapi\Models\Character\CharacterAffiliation;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Character\CharacterRole;
use Seatplus\Eveapi\Models\Contracts\Contract;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;
use Seatplus\Eveapi\Models\Corporation\CorporationMemberTracking;
use Seatplus\Eveapi\Models\LocationRefreshToken;
use Seatplus\Eveapi\Models\RefreshToken;
use Seatplus\Eveapi\Models\Wallet\WalletTransaction;
use Seatplus\Eveapi\Services\ResolveLocation\Finders\ThroughCharacterAssetsFinder;
use Seatplus\Eveapi\Services\ResolveLocation\Finders\ThroughContractsFinder;
use Seatplus\Eveapi\Services\ResolveLocation\Finders\ThroughCorporationMemberTrackingFinder;
use Seatplus\Eveapi\Services\ResolveLocation\Finders\ThroughWalletTransactionsFinder;
use Seatplus\Eveapi\Services\ResolveLocation\Resolver\StructureRefreshTokenFinder;

const STRUCTURE_ID = 1_000_000_000_001;

beforeEach(function () {
    [$this->first, $this->second] = Event::fakeFor(fn () => CharacterInfo::factory()->count(2)->create()->pluck('character_id')->all());
    setStructureTestScopes([$this->first, $this->second], 'esi-universe.read_structures.v1');
});

function setStructureTestScopes(array $characterIds, string ...$scopes): void
{
    RefreshToken::query()->whereIn('character_id', $characterIds)->update(['scopes' => json_encode($scopes)]);
}

function ignoredTracings(int ...$characterIds): Collection
{
    return Collection::make(array_map(fn (int $characterId) => new LocationRefreshToken(['character_id' => $characterId]), $characterIds));
}

function makeStructureTestDirector(int $characterId, int $corporationId): void
{
    CharacterAffiliation::query()->whereKey($characterId)->update(['corporation_id' => $corporationId]);
    CharacterRole::query()->updateOrCreate(['character_id' => $characterId], ['roles' => ['Director']]);
}

dataset('sources', [
    'assets' => [new ThroughCharacterAssetsFinder, fn (int $characterId) => Asset::factory()->create([
        'location_id' => STRUCTURE_ID, 'assetable_id' => $characterId, 'assetable_type' => CharacterInfo::class,
    ])],
    'contract issuer' => [new ThroughContractsFinder, fn (int $characterId) => Contract::factory()->create([
        'start_location_id' => STRUCTURE_ID, 'issuer_id' => $characterId,
    ])],
    'contract assignee' => [new ThroughContractsFinder, fn (int $characterId) => Contract::factory()->create([
        'end_location_id' => STRUCTURE_ID, 'assignee_id' => $characterId,
    ])],
    'corporation members' => [new ThroughCorporationMemberTrackingFinder, fn (int $characterId) => CorporationMemberTracking::factory()->create([
        'location_id' => STRUCTURE_ID, 'character_id' => $characterId,
    ])],
    'wallet transactions' => [new ThroughWalletTransactionsFinder, fn (int $characterId) => WalletTransaction::factory()->create([
        'location_id' => STRUCTURE_ID, 'wallet_transactionable_id' => $characterId, 'wallet_transactionable_type' => CharacterInfo::class,
    ])],
]);

it('returns a token that is not ignored and has the structure scope', function (object $finder, Closure $create) {
    $create($this->first);
    $create($this->second);

    expect($finder->handle(STRUCTURE_ID, ignoredTracings($this->first))->character_id)->toBe($this->second)
        ->and($finder->handle(STRUCTURE_ID, ignoredTracings($this->first, $this->second)))->toBeNull()
        ->and($finder->handle(STRUCTURE_ID + 1, ignoredTracings()))->toBeNull();

    setStructureTestScopes([$this->second], 'other');

    expect($finder->handle(STRUCTURE_ID, ignoredTracings())->character_id)->toBe($this->first)
        ->and($finder->handle(STRUCTURE_ID, ignoredTracings($this->first)))->toBeNull();
})->with('sources');

it('loads only the token it returns', function (object $finder, Closure $create) {
    $create($this->first);
    $create($this->second);

    $loaded = 0;
    RefreshToken::retrieved(function () use (&$loaded) {
        $loaded++;
    });

    expect($finder->handle(STRUCTURE_ID, ignoredTracings()))->toBeInstanceOf(RefreshToken::class)
        ->and($loaded)->toBe(1);
})->with('sources');

it('never returns the ignored party of a contract', function (string $ignored, string $free) {
    Contract::factory()->create([
        'start_location_id' => STRUCTURE_ID,
        $ignored => $this->first,
        $free => $this->second,
    ]);
    $finder = new ThroughContractsFinder;

    expect($finder->handle(STRUCTURE_ID, ignoredTracings($this->first))->character_id)->toBe($this->second);

    setStructureTestScopes([$this->second], 'other');

    expect($finder->handle(STRUCTURE_ID, ignoredTracings($this->first)))->toBeNull();
})->with([
    'issuer' => ['issuer_id', 'assignee_id'],
    'assignee' => ['assignee_id', 'issuer_id'],
]);

dataset('corporation sources', [
    'member tracking' => [new ThroughCorporationMemberTrackingFinder, fn (int $memberId, int $corporationId) => CorporationMemberTracking::factory()->create([
        'location_id' => STRUCTURE_ID, 'character_id' => $memberId, 'corporation_id' => $corporationId,
    ])],
    'corporation wallet' => [new ThroughWalletTransactionsFinder, fn (int $memberId, int $corporationId) => WalletTransaction::factory()->create([
        'location_id' => STRUCTURE_ID, 'wallet_transactionable_id' => $corporationId, 'wallet_transactionable_type' => CorporationInfo::class,
    ])],
]);

describe('director search', function () {
    beforeEach(function () {
        // The first character is a member without the scope, the second one is the director.
        setStructureTestScopes([$this->first], 'other');
        $this->corporation_id = CharacterAffiliation::query()->findOrFail($this->first)->corporation_id;
        makeStructureTestDirector($this->second, $this->corporation_id);
    });

    it('finds the director without the structure scope of the member', function (object $finder, Closure $create) {
        $create($this->first, $this->corporation_id);

        expect($finder->handle(STRUCTURE_ID, ignoredTracings())->character_id)->toBe($this->second);
    })->with('corporation sources');

    it('finds the director if all members at the location are ignored', function (object $finder, Closure $create) {
        $create($this->first, $this->corporation_id);

        expect($finder->handle(STRUCTURE_ID, ignoredTracings($this->first))->character_id)->toBe($this->second);
    })->with('corporation sources');

    it('finds the director if the members at the location have no token', function (object $finder, Closure $create) {
        $create($this->first, $this->corporation_id);
        RefreshToken::query()->whereKey($this->first)->delete();

        expect($finder->handle(STRUCTURE_ID, ignoredTracings())->character_id)->toBe($this->second);
    })->with('corporation sources');

    it('needs the structure scope of the director', function (object $finder, Closure $create) {
        $create($this->first, $this->corporation_id);
        setStructureTestScopes([$this->second], 'esi-corporations.track_members.v1');

        expect($finder->handle(STRUCTURE_ID, ignoredTracings()))->toBeNull();
    })->with('corporation sources');

    it('needs the director role in a corporation at the location', function (object $finder, Closure $create) {
        $create($this->first, $this->corporation_id);
        CharacterRole::query()->whereKey($this->second)->update(['roles' => json_encode(['Accountant'])]);

        expect($finder->handle(STRUCTURE_ID, ignoredTracings()))->toBeNull();

        $otherCorporationId = Event::fakeFor(fn () => CorporationInfo::factory()->create()->corporation_id);
        makeStructureTestDirector($this->second, $otherCorporationId);

        expect($finder->handle(STRUCTURE_ID, ignoredTracings()))->toBeNull();
    })->with('corporation sources');

    it('skips an ignored director for the one of another corporation', function (object $finder, Closure $create) {
        $create($this->first, $this->corporation_id);

        expect($finder->handle(STRUCTURE_ID, ignoredTracings($this->second)))->toBeNull();

        $otherDirector = Event::fakeFor(fn () => CharacterInfo::factory()->create())->character_id;
        setStructureTestScopes([$otherDirector], 'esi-universe.read_structures.v1');
        $otherCorporationId = CharacterAffiliation::query()->findOrFail($otherDirector)->corporation_id;
        makeStructureTestDirector($otherDirector, $otherCorporationId);
        $create($this->first + 1, $otherCorporationId);

        expect($finder->handle(STRUCTURE_ID, ignoredTracings($this->second))->character_id)->toBe($otherDirector);
    })->with('corporation sources');

    it('asks a pilot known through a contract after the director was refused', function () {
        CorporationMemberTracking::factory()->create([
            'location_id' => STRUCTURE_ID, 'character_id' => $this->first, 'corporation_id' => $this->corporation_id,
        ]);
        $pilotB = Event::fakeFor(fn () => CharacterInfo::factory()->create())->character_id;
        setStructureTestScopes([$pilotB], 'esi-universe.read_structures.v1');
        Contract::factory()->create(['start_location_id' => STRUCTURE_ID, 'issuer_id' => $pilotB]);

        $firstRun = new StructureRefreshTokenFinder;
        expect($firstRun->findValidToken(STRUCTURE_ID)->character_id)->toBe($this->second);
        $firstRun->markAsFailed();

        expect((new StructureRefreshTokenFinder)->findValidToken(STRUCTURE_ID)->character_id)->toBe($pilotB);
    });
});
