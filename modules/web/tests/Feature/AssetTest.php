<?php

use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;
use Seatplus\Eveapi\Models\Assets\Asset;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Universe\Category;
use Seatplus\Eveapi\Models\Universe\Group;
use Seatplus\Eveapi\Models\Universe\Location;
use Seatplus\Eveapi\Models\Universe\Station;
use Seatplus\Eveapi\Models\Universe\Type;
use Seatplus\Web\Http\Actions\Character\Asset\GetCharacterAssetLocationAction;

// Run the location action for the test character with the given filters and return its locations.
function assetLocations(CharacterInfo $character, array $filters = []): Collection
{
    $validated = array_merge(['character_ids' => [$character->character_id]], $filters);

    return collect((new GetCharacterAssetLocationAction)->execute($validated)->items());
}

test('is protected by authentication', function () {
    $this->followingRedirects()
        ->get(route('character.assets'))
        ->assertInertia(fn (Assert $page) => $page->component('Auth/Login'));
});

test('renders the assets page with an assets scroll prop', function () {
    Asset::factory()->create([
        'assetable_id' => $this->test_character->character_id,
        'assetable_type' => CharacterInfo::class,
    ]);

    $this->actingAs($this->test_user)
        ->get(route('character.assets'))
        ->assertInertia(
            fn (Assert $page) => $page
                ->component('Character/Assets')
                ->has('dispatchTransferObject')
                ->has('characterIds')
                ->has('assets')
        );
});

test('the action paginates locations and honours only_unknown_locations', function () {
    $unknown = Location::factory()->create();
    $known = Location::factory()->for(Station::factory(), 'locatable')->create();

    foreach ([$known, $unknown] as $location) {
        Asset::factory()->create([
            'assetable_id' => $this->test_character->character_id,
            'location_id' => $location->location_id,
            'root_location_id' => $location->location_id,
            'location_flag' => 'Hangar',
        ]);
    }

    expect(assetLocations($this->test_character))->toHaveCount(2)
        ->and(assetLocations($this->test_character, ['only_unknown_locations' => true]))->toHaveCount(1);
});

test('the action filters locations by a matching asset at any nesting depth', function () {
    $location = Location::factory()->for(Station::factory(), 'locatable')->create();

    // capital (depth 1) → freighter (depth 2) → container (depth 3), all rooted in $location.
    $asset = Asset::factory()->create([
        'assetable_id' => $this->test_character->character_id,
        'location_id' => $location->location_id,
        'root_location_id' => $location->location_id,
        'location_flag' => 'Hangar',
    ]);
    $content = Asset::factory()->create([
        'assetable_id' => $this->test_character->character_id,
        'location_id' => $asset->item_id,
        'root_location_id' => $location->location_id,
        'group_id' => Group::factory(),
    ]);
    $contentContent = Asset::factory()->create([
        'assetable_id' => $this->test_character->character_id,
        'location_id' => $content->item_id,
        'root_location_id' => $location->location_id,
        'type_id' => Type::factory(),
        'group_id' => Group::factory(),
        'category_id' => Category::factory(),
    ]);

    $filters = [
        'systems' => [$location->locatable->system->system_id],
        'regions' => [$location->locatable->system->region->region_id],
        'types' => [$asset->type_id],                      // matches at depth 1
        'groups' => [$content->group_id],                  // matches at depth 2
        'categories' => [$contentContent->category_id],    // matches at depth 3
    ];

    foreach ($filters as $key => $value) {
        expect(assetLocations($this->test_character, [$key => $value]))->toHaveCount(1);
    }
});

test('the action filters locations by region and system (excludes the others)', function () {
    // Two locations in distinct systems/regions, one top-level asset each.
    $locationA = Location::factory()->for(Station::factory(), 'locatable')->create();
    $locationB = Location::factory()->for(Station::factory(), 'locatable')->create();

    foreach ([$locationA, $locationB] as $location) {
        Asset::factory()->create([
            'assetable_id' => $this->test_character->character_id,
            'location_id' => $location->location_id,
            'root_location_id' => $location->location_id,
            'location_flag' => 'Hangar',
        ]);
    }

    // Both show unfiltered; each single filter keeps only its own location (proving the other
    // is excluded — a single-location fixture can't tell "filtered" from "ignored").
    expect(assetLocations($this->test_character))->toHaveCount(2);

    $byRegion = assetLocations($this->test_character, ['regions' => [$locationA->locatable->system->region->region_id]]);
    expect($byRegion)->toHaveCount(1)
        ->and($byRegion->first()->location_id)->toBe($locationA->location_id);

    $bySystem = assetLocations($this->test_character, ['systems' => [$locationB->locatable->system->system_id]]);
    expect($bySystem)->toHaveCount(1)
        ->and($bySystem->first()->location_id)->toBe($locationB->location_id);
});

test('the action text search is case-insensitive', function () {
    $location = Location::factory()->for(Station::factory(), 'locatable')->create();

    // name_normalized is generated as PascalCase ("SodiaTradealinasIbis"); a lower-cased
    // search term must still match it (regression: `like` was case-sensitive on Postgres).
    Asset::factory()->create([
        'assetable_id' => $this->test_character->character_id,
        'location_id' => $location->location_id,
        'root_location_id' => $location->location_id,
        'location_flag' => 'Hangar',
        'name' => 'Sodia Tradealinas Ibis',
    ]);

    expect(assetLocations($this->test_character, ['search' => 'sodia']))->toHaveCount(1);
    expect(assetLocations($this->test_character, ['search' => 'SODIA']))->toHaveCount(1);
    expect(assetLocations($this->test_character, ['search' => 'nomatch']))->toHaveCount(0);
});

function assetIn(int $characterId, string $name, ?int $locationId = null, array $attributes = []): Asset
{
    $locationId ??= Location::factory()->for(Station::factory(), 'locatable')->create()->location_id;

    return Asset::factory()->create([
        'assetable_id' => $characterId,
        'location_id' => $locationId,
        'root_location_id' => $locationId,
        'name' => $name,
        ...$attributes,
    ]);
}

test('the search ignores locations where only a foreign asset matches', function () {
    $characterId = $this->test_character->character_id;
    $matching = assetIn($characterId, 'Sodia');
    $foreignMatch = assetIn($characterId, 'Other');

    foreach ([$foreignMatch->location_id, Asset::ASSET_SAFETY] as $locationId) {
        assetIn($characterId + 1, 'Foreign', $locationId, ['type_name_normalized' => 'Sodia']);
    }

    expect(assetLocations($this->test_character, ['search' => 'sodia'])->pluck('location_id')->all())
        ->toBe([$matching->location_id]);
});

test('the search does not take matches from another location', function () {
    $characterId = $this->test_character->character_id;
    $matching = assetIn($characterId, 'Other', attributes: ['type_name_normalized' => 'Sodia']);
    assetIn($characterId, 'Other');

    expect(assetLocations($this->test_character, ['search' => 'sodia'])->pluck('location_id')->all())
        ->toBe([$matching->location_id]);
});

test('the search finds the locations of every term', function () {
    $characterId = $this->test_character->character_id;
    $first = assetIn($characterId, 'Sodia');
    $second = assetIn($characterId, 'Raven');
    assetIn($characterId, 'Other');

    expect(assetLocations($this->test_character, ['search' => 'sodia raven'])->pluck('location_id')->all())
        ->toBe([$first->location_id, $second->location_id]);
});

test('only_unknown_locations respects the search and the characters', function () {
    $characterId = $this->test_character->character_id;
    [$matching, $other, $foreign] = Location::factory()->count(3)->create()->pluck('location_id');
    assetIn($characterId, 'Sodia', $matching);
    assetIn($characterId, 'Other', $other);
    assetIn($characterId + 1, 'Sodia', $foreign);
    assetIn($characterId, 'Sodia');

    expect(assetLocations($this->test_character, ['only_unknown_locations' => true, 'search' => 'sodia'])->pluck('location_id')->all())
        ->toBe([$matching]);
});

test('a location needs a watched place and a watched item', function () {
    $characterId = $this->test_character->character_id;
    [$system, $region, $elsewhere] = Location::factory()->count(3)->sequence(fn () => [
        'locatable_id' => Station::factory(),
        'locatable_type' => Station::class,
    ])->create();
    assetIn($characterId, 'Type', $system->location_id, ['type_id' => 1, 'category_id' => 20]);
    assetIn($characterId, 'Category', $region->location_id, ['type_id' => 2, 'category_id' => 10]);
    assetIn($characterId, 'Type', $elsewhere->location_id, ['type_id' => 1, 'category_id' => 20]);

    $places = [
        'systems' => [$system->locatable->system->system_id],
        'regions' => [$region->locatable->system->region->region_id],
    ];

    expect(assetLocations($this->test_character, [...$places, 'types' => [1], 'categories' => [10]])->pluck('location_id')->all())
        ->toBe([$system->location_id, $region->location_id])
        ->and(assetLocations($this->test_character, [...$places, 'types' => [1]])->pluck('location_id')->all())
        ->toBe([$system->location_id]);
});

test('item() returns the item plus one level of contents as JSON for the modal', function () {
    $container = Asset::factory()->create([
        'assetable_id' => $this->test_character->character_id,
        'assetable_type' => CharacterInfo::class,
    ]);
    $inside = Asset::factory()->create([
        'assetable_id' => $this->test_character->character_id,
        'assetable_type' => CharacterInfo::class,
        'location_id' => $container->item_id,
    ]);

    $this->actingAs($this->test_user)
        ->withHeader('X-Modal', 'true')
        ->getJson(route('character.item', [
            'character_id' => $this->test_character->character_id,
            'item_id' => $container->item_id,
        ]))
        ->assertOk()
        ->assertJsonFragment(['item_id' => $inside->item_id]);
});

test('item() renders the ItemDetails page on a direct (shareable) visit', function () {
    $container = Asset::factory()->create([
        'assetable_id' => $this->test_character->character_id,
        'assetable_type' => CharacterInfo::class,
    ]);

    $this->actingAs($this->test_user)
        ->get(route('character.item', [
            'character_id' => $this->test_character->character_id,
            'item_id' => $container->item_id,
        ]))
        ->assertInertia(fn (Assert $page) => $page->component('Character/ItemDetails')->has('item'));
});

// A location + a top-level container (100) holding a depth-2 matching asset (200), plus a
// separate non-matching top-level item (300). Returns the character id and the location.
function seedLocationWithNestedMatch(CharacterInfo $character): array
{
    $characterId = $character->character_id;
    $location = Location::factory()->for(Station::factory(), 'locatable')->create();

    Asset::factory()->create([
        'item_id' => 100, 'assetable_id' => $characterId, 'assetable_type' => CharacterInfo::class,
        'location_id' => $location->location_id, 'root_location_id' => $location->location_id,
        'root_item_id' => 100, 'location_flag' => 'Hangar', 'name' => 'Container',
    ]);
    Asset::factory()->create([ // nested match — rolls up to top-level 100 via root_item_id
        'item_id' => 200, 'assetable_id' => $characterId, 'assetable_type' => CharacterInfo::class,
        'location_id' => 100, 'root_location_id' => $location->location_id,
        'root_item_id' => 100, 'name' => 'Sodia Ibis',
    ]);
    Asset::factory()->create([ // separate top-level item, no match
        'item_id' => 300, 'assetable_id' => $characterId, 'assetable_type' => CharacterInfo::class,
        'location_id' => $location->location_id, 'root_location_id' => $location->location_id,
        'root_item_id' => 300, 'location_flag' => 'Hangar', 'name' => 'Other',
    ]);

    return [$characterId, $location];
}

test('location() returns only the top-level items that match at any depth (filtered)', function () {
    [$characterId, $location] = seedLocationWithNestedMatch($this->test_character);

    $this->actingAs($this->test_user)
        ->getJson(route('character.location', [
            'location_id' => $location->location_id,
            'character_ids' => [$characterId],
            'search' => 'sodia',
        ]))
        ->assertOk()
        ->assertJsonFragment(['item_id' => 100])   // top-level container that holds the match
        ->assertJsonMissing(['item_id' => 300])    // non-matching top-level excluded
        ->assertJsonPath('meta.total', 1);
});

test('location() finds no matches from another location', function () {
    [$characterId, $location] = seedLocationWithNestedMatch($this->test_character);
    assetIn($characterId, 'Other', attributes: ['type_name_normalized' => 'Raven', 'item_id' => 400, 'root_item_id' => 400]);

    $this->actingAs($this->test_user)
        ->getJson(route('character.location', [
            'location_id' => $location->location_id,
            'character_ids' => [$characterId],
            'search' => 'raven',
        ]))
        ->assertOk()
        ->assertJsonPath('meta.total', 0);
});

test('location() returns the location direct children unfiltered', function () {
    [$characterId, $location] = seedLocationWithNestedMatch($this->test_character);

    $this->actingAs($this->test_user)
        ->getJson(route('character.location', [
            'location_id' => $location->location_id,
            'character_ids' => [$characterId],
        ]))
        ->assertOk()
        // the two top-level items (100, 300) — not the nested 200
        ->assertJsonPath('meta.total', 2)
        ->assertJsonFragment(['item_id' => 100])
        ->assertJsonFragment(['item_id' => 300])
        ->assertJsonMissing(['item_id' => 200]);
});

test('location() returns nothing for a character the user is not authorised for', function () {
    $location = Location::factory()->for(Station::factory(), 'locatable')->create();
    $other = CharacterInfo::factory()->create(); // not owned/affiliated by the test user

    Asset::factory()->create([
        'item_id' => 999, 'assetable_id' => $other->character_id, 'assetable_type' => CharacterInfo::class,
        'location_id' => $location->location_id, 'root_location_id' => $location->location_id,
        'root_item_id' => 999, 'location_flag' => 'Hangar',
    ]);

    $this->actingAs($this->test_user)
        ->getJson(route('character.location', [
            'location_id' => $location->location_id,
            'character_ids' => [$other->character_id],
        ]))
        ->assertOk()
        ->assertJsonPath('meta.total', 0); // requested id intersected out of the authorised set
});

test('index provides region/system filter options from the character locations', function () {
    $location = Location::factory()->for(Station::factory(), 'locatable')->create();
    Asset::factory()->create([
        'assetable_id' => $this->test_character->character_id,
        'assetable_type' => CharacterInfo::class,
        'location_id' => $location->location_id,
        'root_location_id' => $location->location_id,
        'location_flag' => 'Hangar',
    ]);

    $this->actingAs($this->test_user)
        ->get(route('character.assets'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('filterOptions.regions', 1)
            ->has('filterOptions.systems', 1));
});
