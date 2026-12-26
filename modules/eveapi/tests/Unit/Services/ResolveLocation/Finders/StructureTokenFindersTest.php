<?php

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Event;
use Seatplus\Eveapi\Models\Assets\Asset;
use Seatplus\Eveapi\Models\Character\CharacterAffiliation;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Character\CharacterRole;
use Seatplus\Eveapi\Models\Contracts\Contract;
use Seatplus\Eveapi\Models\Corporation\CorporationMemberTracking;
use Seatplus\Eveapi\Models\LocationRefreshToken;
use Seatplus\Eveapi\Models\RefreshToken;
use Seatplus\Eveapi\Models\Wallet\WalletTransaction;
use Seatplus\Eveapi\Services\ResolveLocation\Finders\ThroughCharacterAssetsFinder;
use Seatplus\Eveapi\Services\ResolveLocation\Finders\ThroughContractsFinder;
use Seatplus\Eveapi\Services\ResolveLocation\Finders\ThroughCorporationMemberTrackingFinder;
use Seatplus\Eveapi\Services\ResolveLocation\Finders\ThroughWalletTransactionsFinder;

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

describe('director search through member tracking', function () {
    beforeEach(function () {
        setStructureTestScopes([$this->first], 'other');
        setStructureTestScopes([$this->second], 'esi-corporations.track_members.v1');
        $corporationId = CharacterAffiliation::query()->findOrFail($this->first)->corporation_id;
        CharacterAffiliation::query()->whereKey($this->second)->update(['corporation_id' => $corporationId]);
        CharacterRole::query()->updateOrCreate(['character_id' => $this->second], ['roles' => ['Director']]);
        CorporationMemberTracking::factory()->create([
            'location_id' => STRUCTURE_ID, 'character_id' => $this->first, 'corporation_id' => $corporationId,
        ]);
        $this->finder = new ThroughCorporationMemberTrackingFinder;
    });

    it('is not narrowed by the structure scope of the member', function () {
        expect($this->finder->handle(STRUCTURE_ID, ignoredTracings())->character_id)->toBe($this->second);
    });

    it('skips corporations whose members at the location are all ignored', function () {
        expect($this->finder->handle(STRUCTURE_ID, ignoredTracings($this->first)))->toBeNull();
    });

    it('skips corporations whose members at the location have no token', function () {
        RefreshToken::query()->whereKey($this->first)->delete();

        expect($this->finder->handle(STRUCTURE_ID, ignoredTracings()))->toBeNull();
    });
});
