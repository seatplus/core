<?php

use Inertia\DeferProp;
use Inertia\ScrollProp;
use Seatplus\Eveapi\Models\Assets\Asset;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Character\CorporationHistory;
use Seatplus\Eveapi\Models\Contracts\Contract;
use Seatplus\Eveapi\Models\Contracts\ContractItem;
use Seatplus\Eveapi\Models\Skills\Skill;
use Seatplus\Eveapi\Models\Universe\Category;
use Seatplus\Eveapi\Models\Universe\Group;
use Seatplus\Eveapi\Models\Universe\Location;
use Seatplus\Eveapi\Models\Universe\Station;
use Seatplus\Eveapi\Models\Universe\Type;
use Seatplus\Eveapi\Models\Wallet\WalletJournal;
use Seatplus\Web\Services\CharacterInspectionScrollProps;

// Regression: reviewing an applicant (and observing an employee) reuse CharacterInspectionScrollProps
// for the shared tabs. Skills and Contacts render from page props, so the service must build them —
// otherwise those tabs are blank even though the data is in the DB (visible on the character pages).
it('builds resolvable skills and a wired contacts prop per inspected character', function () {
    $character = CharacterInfo::factory()->create();
    $skill = Skill::factory()->create(['character_id' => $character->character_id]);

    $props = resolve(CharacterInspectionScrollProps::class)->build([(int) $character->character_id], request());

    expect($props)->toHaveKeys(['skills', 'skillQueue', 'contacts', 'mailHeaders'])
        ->and($props['contacts'])->toBeInstanceOf(DeferProp::class);

    // Resolving the deferred skills prop yields the character's own skills, keyed by character_id.
    $skills = ($props['skills'])();

    expect($skills->get($character->character_id))->toHaveCount(1)
        ->and($skills->get($character->character_id)->first()->skill_id)->toBe($skill->skill_id);
});

// The Corporation History tab renders from a per-character scroll prop (migrated off the legacy
// axios InfiniteLoadingHelper), so the service must build a corporation_history_<id> prop that
// paginates the character's history.
it('builds a paginated corporation-history scroll prop per inspected character', function () {
    $character = CharacterInfo::factory()->create();
    $history = CorporationHistory::factory()->create(['character_id' => $character->character_id]);

    $props = resolve(CharacterInspectionScrollProps::class)->build([(int) $character->character_id], request());

    $key = "corporation_history_{$character->character_id}";

    expect($props)->toHaveKey($key);

    $paginator = ($props[$key])();

    expect($paginator->total())->toBe(1)
        ->and($paginator->first()->record_id)->toBe($history->record_id);
});

// The Contracts tab renders through native <InfiniteScroll> over per-character scroll props
// (migrated off the axios InfiniteLoadingHelper): an all-contracts prop always, plus a
// watchlist-filtered prop when the posting/observed corp defines a watchlist.
it('builds an all-contracts scroll prop and a watchlist-filtered one per inspected character', function () {
    $character = CharacterInfo::factory()->create();

    $location = Location::factory()->for(Station::factory(), 'locatable')->create();
    $contract = Contract::factory()->create([
        'start_location_id' => $location->location_id,
        'end_location_id' => $location->location_id,
        'assignee_id' => $character->character_id,
    ]);
    $character->contracts()->attach($contract);

    $category = Category::factory()->create();
    $group = Group::factory()->create(['category_id' => $category->category_id]);
    $type = Type::factory()->create(['group_id' => $group->group_id]);
    ContractItem::factory()->create(['contract_id' => $contract->contract_id, 'type_id' => $type->type_id]);

    $watchlist = ['categories' => [$category->category_id]];

    $props = resolve(CharacterInspectionScrollProps::class)->build([(int) $character->character_id], request(), $watchlist);

    $allKey = "contracts_{$character->character_id}";
    $watchlistKey = "watchlist_contracts_{$character->character_id}";

    expect($props)->toHaveKeys([$allKey, $watchlistKey]);

    // All-contracts prop returns the contract; the watchlist prop, filtered to its category, still does.
    expect(($props[$allKey])()->total())->toBe(1)
        ->and(($props[$watchlistKey])()->total())->toBe(1)
        ->and(($props[$watchlistKey])()->first()['contract_id'])->toBe($contract->contract_id);
});

it('omits the watchlist-contracts prop when the posting has no watchlist', function () {
    $character = CharacterInfo::factory()->create();

    $props = resolve(CharacterInspectionScrollProps::class)->build([(int) $character->character_id], request());

    expect($props)->toHaveKey("contracts_{$character->character_id}")
        ->and($props)->not->toHaveKey("watchlist_contracts_{$character->character_id}");
});

describe('the asset props', function () {
    beforeEach(function () {
        $this->character = CharacterInfo::factory()->create();
        [$this->watched, $this->known] = Location::factory()->count(2)->sequence(fn () => [
            'locatable_id' => Station::factory(),
            'locatable_type' => Station::class,
        ])->create()->all();
        $this->unknown = Location::factory()->create();

        foreach ([$this->watched, $this->known, $this->unknown] as $index => $location) {
            Asset::factory()->create([
                'assetable_id' => $this->character->character_id,
                'location_id' => $location->location_id,
                'root_location_id' => $location->location_id,
                'type_id' => $index + 1,
            ]);
        }

        $this->locationIds = fn (ScrollProp $prop): array => $prop()->pluck('location_id')->sort()->values()->all();
    });

    it('list all, the unknown and the watchlisted locations', function (array $watchlist) {
        $watchlist = $watchlist ?: ['systems' => [$this->watched->locatable->system_id]];

        $props = resolve(CharacterInspectionScrollProps::class)->build([$this->character->character_id], request(), $watchlist);

        expect($props)->toHaveKeys(['assets', 'unknown_assets', 'watchlist_assets'])
            ->and(($this->locationIds)($props['assets']))->toBe(collect([$this->watched, $this->known, $this->unknown])->pluck('location_id')->sort()->values()->all())
            ->and(($this->locationIds)($props['unknown_assets']))->toBe([$this->unknown->location_id])
            ->and(($this->locationIds)($props['watchlist_assets']))->toBe([$this->watched->location_id]);
    })->with([
        'by system' => [[]],
        'by type' => [['types' => [1]]],
    ]);

    it('omit the watchlist without criteria', function (array $watchlist) {
        $props = resolve(CharacterInspectionScrollProps::class)->build([$this->character->character_id], request(), $watchlist);

        expect($props)->toHaveKeys(['assets', 'unknown_assets'])
            ->not->toHaveKey('watchlist_assets');
    })->with([
        'no watchlist' => [[]],
        'empty watchlist' => [['systems' => [], 'types' => []]],
    ]);

    it('paginate independently of each other', function () {
        Location::factory()->count(15)->create()->each(fn (Location $location) => Asset::factory()->create([
            'assetable_id' => $this->character->character_id,
            'location_id' => $location->location_id,
            'root_location_id' => $location->location_id,
            'type_id' => 1,
        ]));
        request()->merge(['unknown_assets' => 2]);

        $props = resolve(CharacterInspectionScrollProps::class)->build([$this->character->character_id], request(), ['types' => [1]]);

        expect($props['assets']())->currentPage()->toBe(1)->getPageName()->toBe('assets')
            ->and($props['unknown_assets']())->currentPage()->toBe(2)->getPageName()->toBe('unknown_assets')
            ->and($props['watchlist_assets']())->currentPage()->toBe(1)->getPageName()->toBe('watchlist_assets');
    });
});

describe('the journal filter', function () {
    beforeEach(function () {
        [$this->first, $this->second, $this->stranger] = CharacterInfo::factory()->count(3)->create()->all();

        foreach ([
            [$this->first, ['player_donation', 'player_donation', 'bounty']],
            [$this->second, ['bounty', 'market_escrow']],
            [$this->stranger, ['insurance']],
        ] as [$character, $refTypes]) {
            foreach ($refTypes as $refType) {
                WalletJournal::factory()->create([
                    'wallet_journable_id' => $character->character_id,
                    'wallet_journable_type' => CharacterInfo::class,
                    'ref_type' => $refType,
                ]);
            }
        }

        $this->build = fn (): array => resolve(CharacterInspectionScrollProps::class)
            ->build([$this->first->character_id, $this->second->character_id], request());
        $this->journalTotals = fn (array $props): array => array_map(
            fn (CharacterInfo $character): int => $props["journal_{$character->character_id}"]()->total(),
            [$this->first, $this->second],
        );
    });

    it('offers each entry type of the inspected characters once', function () {
        $props = ($this->build)();

        expect($props)->toHaveKey('ref_types');

        $refTypes = is_callable($props['ref_types']) ? $props['ref_types']() : $props['ref_types'];

        expect(collect($refTypes)->all())->toBe(['bounty', 'market_escrow', 'player_donation']);
    });

    it('narrows the journals of all inspected characters', function (array $refTypes, array $totals) {
        request()->merge(['ref_type' => $refTypes]);

        expect(($this->journalTotals)(($this->build)()))->toBe($totals);
    })->with([
        'one type' => [['bounty'], [1, 1]],
        'two types' => [['bounty', 'player_donation'], [3, 1]],
        'a type only one character has' => [['market_escrow'], [0, 1]],
    ]);

    it('shows everything for an empty or malformed filter', function (mixed $refType) {
        request()->merge(['ref_type' => $refType]);

        expect(($this->journalTotals)(($this->build)()))->toBe([3, 2]);
    })->with([
        'text' => ['x'],
        'null' => [null],
        'empty list' => [[]],
        'list with null' => [[null]],
        'nested list' => [[['bounty']]],
    ]);
});
