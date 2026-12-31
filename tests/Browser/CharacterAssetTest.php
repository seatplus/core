<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Seatplus\Eveapi\Models\Assets\Asset;
use Seatplus\Eveapi\Models\Universe\Location;
use Seatplus\Eveapi\Models\Universe\Station;

require_once __DIR__.'/helpers.php';

/*
 * Character assets browser tests — run against the real assembled core app.
 *
 * Covers the modernized assets view: the page-level Inertia <InfiniteScroll> over the
 * `assets` scroll prop (locations paginated with pageName 'assets'), the on-demand contents
 * modal (X-Modal fetch), and the shareable character.item deep link that renders the full
 * ItemDetails page on direct visit. Assets nest up to three levels (capital ship → freighter
 * → container → cargo); every child's location_id is its parent's item_id and every descendant
 * carries the top location's root_location_id (the flat descendant filter). A user always sees
 * their OWN characters' assets, so no permission is granted. Provisioning comes from the suite
 * helper actingAsCharacter() (core tests/Pest.php).
 */

uses(RefreshDatabase::class);

/** Opens the panel that holds the filter fields on a phone; the desktop shows them on the page. */
function openAssetFilters($page, string $device = 'iphone'): void
{
    if ($device !== 'iphone') {
        return;
    }

    $page->click('button[data-test=asset-filters]');
    // The panel slides in from the right.
    waitUntil($page, "document.querySelector('[data-test=slide-over]')?.getBoundingClientRect().right === window.innerWidth", 3000);
}

function closeAssetFilters($page, string $device = 'iphone'): void
{
    if ($device !== 'iphone') {
        return;
    }

    $page->click('Show results');
    waitUntil($page, "! document.querySelector('[role=dialog]')", 3000);
}

/** A JS expression: the fields of the asset filter that are on the page. */
function assetFilterFields(): string
{
    return "['search', 'region-filter', 'system-filter', 'compact-view'].filter((id) => document.getElementById(id)).length";
}

/** A JS expression: $element is on the screen and nothing covers its centre. */
function isUncovered(string $element): string
{
    return <<<JS
        ((element) => {
            const { left, top, width, height } = element.getBoundingClientRect();

            return element.contains(document.elementFromPoint(left + width / 2, top + height / 2));
        })({$element})
        JS;
}

/** @return list<Location> */
function makeAssetLocations($character, int $count, array $assetAttributes = []): array
{
    return collect(range(1, $count))->map(function () use ($character, $assetAttributes) {
        $location = Location::factory()->for(Station::factory(), 'locatable')->create();
        $asset = makeCharacterAsset($character, $location->location_id, $location->location_id, $assetAttributes);
        $asset->update(['root_item_id' => $asset->item_id]);

        return $location;
    })->all();
}

it('merges the next locations page in on scroll', function (string $device) {
    $character = actingAsCharacter();

    // >1 paginator page of locations (15/page) so the `assets` scroll prop has a next page.
    collect(range(1, 20))->each(function () use ($character) {
        $location = Location::factory()->for(Station::factory(), 'locatable')->create();
        makeCharacterAsset($character, $location->location_id, $location->location_id);
    });

    $rows = '#assets-body > *';

    $page = deviceVisit($device, '/character/assets');
    $page->assertNoSmoke();
    $page->waitForText('Character Assets');

    // The first page of location cards comes straight from the scroll prop, so it is present
    // immediately (no async needed to exist).
    $before = (int) $page->script("document.querySelectorAll('{$rows}').length");
    expect($before)->toBeGreaterThan(0);

    // The list scrolls inside the layout's <main class="… overflow-y-auto">, not the window.
    // Re-scroll it to the bottom on every poll (comma expression) so InfiniteScroll's end
    // trigger fires; passes once the next page has merged in.
    $page->assertScript("(document.getElementById('assets-body').closest('.overflow-y-auto').scrollTo(0, 1e6), document.querySelectorAll('{$rows}').length > {$before})");

    snap($page, "character-assets-infinite-scroll-{$device}");
})->with(['desktop', 'iphone']);

it('drills three levels deep via the shareable item deep link', function (string $device) {
    $character = actingAsCharacter();
    ['capital' => $capital, 'freighter' => $freighter, 'container' => $container, 'cargo' => $cargo] = makeNestedAssetChain($character);

    $page = deviceVisit($device, '/character/assets');
    $page->assertNoSmoke();
    $page->waitForText('Character Assets');

    // The top-level capital ship renders in its location list with a contents affordance:
    // the chevron links to the shareable character.item URL.
    assetTextVisible($page, $capital->name);
    $page->assertPresent("a[href*='/item/{$capital->item_id}']");

    // Follow that shareable link down each containment level. The item() page renders one
    // level of contents, so each parent's ItemDetails shows the next-deeper asset.
    $level2 = deviceVisit($device, route('character.item', ['character_id' => $character->character_id, 'item_id' => $capital->item_id], false));
    $level2->assertNoSmoke();
    $level2->waitForText($freighter->name);

    $level3 = deviceVisit($device, route('character.item', ['character_id' => $character->character_id, 'item_id' => $freighter->item_id], false));
    $level3->assertNoSmoke();
    $level3->waitForText($container->name);

    // Three layers of nesting: the container's page shows the cargo inside it.
    $level4 = deviceVisit($device, route('character.item', ['character_id' => $character->character_id, 'item_id' => $container->item_id], false));
    $level4->assertNoSmoke();
    $level4->waitForText($cargo->name);

    snap($level4, "character-assets-deeplink-depth-three-{$device}");
})->with(['desktop', 'iphone']);

it('opens a container’s contents in a modal on click', function (string $device) {
    $character = actingAsCharacter();
    ['capital' => $capital, 'freighter' => $freighter] = makeNestedAssetChain($character);

    $page = deviceVisit($device, '/character/assets');
    $page->assertNoSmoke();
    $page->waitForText('Character Assets');
    assetTextVisible($page, $capital->name);

    // Clicking the capital's contents affordance opens the modal and fetches its one level of
    // contents on demand (X-Modal) — the freighter appears without a full page navigation.
    $page->click("a[href*='/item/{$capital->item_id}']");
    $page->waitForText($freighter->name);

    snap($page, "character-assets-contents-modal-{$device}");
})->with(['desktop', 'iphone']);

it('opens the contents modal close to the bottom edge of a phone', function () {
    $character = actingAsCharacter();
    ['capital' => $capital, 'freighter' => $freighter] = makeNestedAssetChain($character);

    $page = deviceVisit('iphone', '/character/assets');
    $page->waitForText('Character Assets');
    assetTextVisible($page, $capital->name);

    $page->click("a[href*='/item/{$capital->item_id}']");
    $page->waitForText($freighter->name);

    $page->assertScript("Math.round(window.innerHeight - document.querySelector('[role=dialog] .shadow-xl').getBoundingClientRect().bottom)", 16);
});

it('surfaces asset safety as its own location', function (string $device) {
    $character = actingAsCharacter();

    // Asset-safety items carry the sentinel location id; the action prepends a synthetic
    // location for them on page 1 (uncommon in practice, hence a dedicated edge-case check).
    $safety = makeCharacterAsset($character, Asset::ASSET_SAFETY, Asset::ASSET_SAFETY, ['location_flag' => 'AssetSafety']);

    $page = deviceVisit($device, '/character/assets');
    $page->assertNoSmoke();
    $page->waitForText('Character Assets');
    assetTextVisible($page, $safety->name);

    snap($page, "character-assets-asset-safety-{$device}");
})->with(['desktop', 'iphone']);

it('narrows a location to only the top-level items that match the search at any depth', function (string $device) {
    $character = actingAsCharacter();

    $location = Location::factory()->for(Station::factory(), 'locatable')->create();
    $root = $location->location_id;

    // A top-level container ("Praetor Bay") that HOLDS a nested asset named to match the search…
    $container = makeCharacterAsset($character, $root, $root, ['name' => 'Praetor Bay']);
    $container->update(['root_item_id' => $container->item_id]);
    $nested = makeCharacterAsset($character, $container->item_id, $root, ['name' => 'Herpaderp Ibis', 'location_flag' => 'Cargo']);
    $nested->update(['root_item_id' => $container->item_id]);

    // …and a separate top-level item that does NOT match.
    $other = makeCharacterAsset($character, $root, $root, ['name' => 'Quafe Crate']);
    $other->update(['root_item_id' => $other->item_id]);

    $page = deviceVisit($device, '/character/assets');
    $page->assertNoSmoke();
    $page->waitForText('Character Assets');

    // Unfiltered, the location lazy-loads both of its top-level items (scroll to trigger).
    assetTextVisible($page, 'Praetor Bay');
    assetTextVisible($page, 'Quafe Crate');

    // Searching "herp" matches the nested asset ("Herpaderp Ibis") and rolls it up to its top-level
    // container via root_item_id: only "Praetor Bay" survives, the unrelated top-level item drops out.
    // Drives the shell re-query AND the per-location filtered-top-level refetch end-to-end.
    openAssetFilters($page, $device);
    $page->type('search', 'herp');
    // The filtered re-query rebuilds the location list, which lazy-loads on scroll again.
    assertAssetsScript($page, "document.body.innerText.includes('Praetor Bay') && !document.body.innerText.includes('Quafe Crate')");
    $page->assertNoSmoke();

    snap($page, "character-assets-search-{$device}");
})->with(['desktop', 'iphone']);

it('renders a location for every character the user owns', function (string $device) {
    $mainCharacter = actingAsCharacter();
    $secondCharacter = attachOwnedCharacter($mainCharacter);

    // Each owned character holds assets in its own station. The view aggregates over every
    // character the user owns (getCharacterIds), so BOTH locations must render — a single-character
    // scope would show only the main's.
    $locationA = Location::factory()->for(Station::factory(), 'locatable')->create();
    $locationB = Location::factory()->for(Station::factory(), 'locatable')->create();
    makeCharacterAsset($mainCharacter, $locationA->location_id, $locationA->location_id);
    makeCharacterAsset($secondCharacter, $locationB->location_id, $locationB->location_id);

    $page = deviceVisit($device, '/character/assets');
    $page->assertNoSmoke();
    $page->waitForText('Character Assets');

    // Location cards are shells from the scroll prop, so their "system - station" header renders
    // immediately (before the per-location lazy load). Assert both stations are present.
    $page->waitForText($locationA->locatable->name);
    $page->waitForText($locationB->locatable->name);

    snap($page, "character-assets-multiple-characters-{$device}");
})->with(['desktop', 'iphone']);

it('filters the location list by region', function (string $device) {
    $character = actingAsCharacter();

    $locationA = Location::factory()->for(Station::factory(), 'locatable')->create();
    $locationB = Location::factory()->for(Station::factory(), 'locatable')->create();
    makeCharacterAsset($character, $locationA->location_id, $locationA->location_id);
    makeCharacterAsset($character, $locationB->location_id, $locationB->location_id);

    $regionA = $locationA->locatable->system->region->name;
    $stationA = $locationA->locatable->name;
    $stationB = $locationB->locatable->name;

    $page = deviceVisit($device, '/character/assets');
    $page->assertNoSmoke();
    $page->waitForText('Character Assets');
    $page->waitForText($stationA);
    $page->waitForText($stationB);

    // Pick location A's region in the combobox (mirrors the wallet-filter pattern: type to filter
    // the options, then click the match). The region name only appears as a combobox option, never
    // in a card header, so it is an unambiguous click target. The shell list re-queries and drops B.
    openAssetFilters($page, $device);
    $page->type('region-filter', $regionA);
    $page->waitForText($regionA);
    $page->click($regionA);

    $page->assertScript(sprintf(
        '(document.body.innerText.includes(%s) && !document.body.innerText.includes(%s))',
        json_encode($stationA),
        json_encode($stationB),
    ));
    $page->assertNoSmoke();

    snap($page, "character-assets-region-filter-{$device}");
})->with(['desktop', 'iphone']);

it('counts the items of a location in the singular and the plural', function (string $device) {
    $character = actingAsCharacter();
    foreach ([1, 2] as $count) {
        $location = Location::factory()->for(Station::factory(), 'locatable')->create();
        // A random name that starts with an s would follow "1 item" and read as "1 items".
        collect(range(1, $count))->each(fn () => makeCharacterAsset($character, $location->location_id, $location->location_id, ['name' => 'Praetor Bay']));
    }

    $page = deviceVisit($device, '/character/assets');
    $page->waitForText('Character Assets');

    assertAssetsScript($page, "/\\b2 items\\b/.test(document.getElementById('assets-body').innerText)");
    assertAssetsScript($page, "/\\b1 item\\b/.test(document.getElementById('assets-body').innerText)");
    $page->assertDontSee('1 items');
})->with(['desktop', 'iphone']);

it('names no selected entities without a selection', function (string $device) {
    $character = actingAsCharacter();
    $location = Location::factory()->for(Station::factory(), 'locatable')->create();
    foreach (['Praetor Bay', 'Quafe Crate'] as $name) {
        $asset = makeCharacterAsset($character, $location->location_id, $location->location_id, ['name' => $name]);
        $asset->update(['root_item_id' => $asset->item_id]);
    }

    $page = deviceVisit($device, '/character/assets');
    assetTextVisible($page, 'Quafe Crate');
    $page->assertDontSee('Selected Entities');

    // The search sends the character ids, which are not a selection.
    openAssetFilters($page, $device);
    $page->type('search', 'praetor');
    assertAssetsScript($page, "document.body.innerText.includes('Praetor Bay') && ! document.body.innerText.includes('Quafe Crate')");
    $page->assertDontSee('Selected Entities');
})->with(['desktop', 'iphone']);

it('names the selected entities', function (string $device) {
    $character = actingAsCharacter();

    $page = deviceVisit($device, "/character/assets?character_ids[]={$character->character_id}");
    $page->waitForText('Character Assets');

    waitUntil($page, "document.querySelector('main').innerText.includes('Selected Entities')", 3000);
    waitUntil($page, "document.querySelector('main').innerText.includes(".json_encode($character->name).')', 3000);
})->with(['desktop', 'iphone']);

it('has a search field for the assets', function () {
    actingAsCharacter();

    $page = visit('/character/assets');
    $page->waitForText('Character Assets');

    $page->assertAttribute('#search', 'type', 'search');
});

it('switches to the compact view with the keyboard', function () {
    $character = actingAsCharacter();
    $location = Location::factory()->for(Station::factory(), 'locatable')->create();
    $asset = makeCharacterAsset($character, $location->location_id, $location->location_id);
    $switch = "document.querySelector('main [role=switch]')";
    $isCompact = "document.getElementById('assets-body').innerText.includes('Quantity')";

    $page = visit('/character/assets');
    assetTextVisible($page, $asset->name);
    $page->assertScript($isCompact, false);

    tabToWithVisibleFocus($page, $switch);
    pressOnFocused($page, 'Space');
    waitUntil($page, "{$switch}.getAttribute('aria-checked') === 'true' && {$isCompact}", 3000);

    pressOnFocused($page, 'Space');
    waitUntil($page, "{$switch}.getAttribute('aria-checked') === 'false' && ! {$isCompact}", 3000);
});

it('shows the focus on an asset with contents and opens it with the keyboard', function (bool $isCompact) {
    $character = actingAsCharacter();
    ['capital' => $capital, 'freighter' => $freighter] = makeNestedAssetChain($character);
    $link = "document.querySelector('#assets-body a[href*=\"/item/{$capital->item_id}\"]')";
    // The row may show the focus instead of the link that covers it.
    $indicator = '['.visibleOutlineAndShadow($link).', '.visibleOutlineAndShadow("{$link}.closest('li')").'].join()';

    $page = visit('/character/assets');
    assetTextVisible($page, $capital->name);
    if ($isCompact) {
        $page->script("document.querySelector('main [role=switch]').click()");
        waitUntil($page, "document.getElementById('assets-body').innerText.includes('Quantity')", 3000);
    }
    waitUntil($page, "!! {$link}", 3000);
    $unfocused = $page->script($indicator);

    tabTo($page, $link);
    waitUntil($page, "{$indicator} !== ".json_encode($unfocused), 2000);

    pressOnFocused($page, 'Enter');
    $page->waitForText($freighter->name);
})->with(['wide' => false, 'compact' => true]);

it('shows the quantity of an asset in full with thousands separators', function (string $device, bool $isCompact) {
    $character = actingAsCharacter();
    $location = Location::factory()->for(Station::factory(), 'locatable')->create();
    makeCharacterAsset($character, $location->location_id, $location->location_id, ['name' => 'Mineral Stack', 'quantity' => 1_234_567_890]);
    $row = "[...document.querySelectorAll('#assets-body li')].findLast((row) => row.innerText.includes('Mineral Stack'))";

    $page = deviceVisit($device, '/character/assets');
    assetTextVisible($page, 'Mineral Stack');
    if ($isCompact) {
        openAssetFilters($page, $device);
        $page->script("document.getElementById('compact-view').click()");
        waitUntil($page, "document.getElementById('compact-view').getAttribute('aria-checked') === 'true' && !! {$row}?.matches('.grid')", 3000);
        closeAssetFilters($page, $device);
    }

    expect(cutTexts($page, $row, ['1,234,567,890']))->toBe([]);
    // A number that is wider than its column covers the text beside it.
    expect($page->script(<<<JS
        (() => {
            const walker = document.createTreeWalker({$row}, NodeFilter.SHOW_TEXT);
            const boxes = [];
            while (walker.nextNode()) {
                const range = document.createRange();
                range.selectNodeContents(walker.currentNode);
                if (walker.currentNode.textContent.trim() !== '') boxes.push([walker.currentNode.textContent.trim(), range.getBoundingClientRect()]);
            }
            const [, quantity] = boxes.find(([text]) => text === '1,234,567,890');

            return boxes
                .filter(([text, box]) => ! ['1,234,567,890', '×'].includes(text) && box.width > 0
                    && box.left < quantity.right && box.right > quantity.left && box.top < quantity.bottom && box.bottom > quantity.top)
                .map(([text]) => text);
        })()
        JS))->toBe([]);
})->with(['desktop', 'iphone'])->with(['wide' => false, 'compact' => true]);

it('aligns the images and names of the assets whatever their quantity', function (string $device) {
    $character = actingAsCharacter();
    $location = Location::factory()->for(Station::factory(), 'locatable')->create();
    $quantities = [1, 25, 42_600, 920_000, 1_845_000, 1_234_567_890];
    foreach ($quantities as $quantity) {
        makeCharacterAsset($character, $location->location_id, $location->location_id, ['name' => null, 'quantity' => $quantity, 'is_singleton' => false]);
    }

    $page = deviceVisit($device, '/character/assets');
    assetTextVisible($page, '1,234,567,890');
    waitUntil($page, "document.querySelectorAll('#assets-body li').length === 6", 3000);

    $layout = $page->script(<<<'JS'
        (() => {
            const rows = [...document.querySelectorAll('#assets-body li')];
            const boxOf = (node) => { const range = document.createRange(); range.selectNodeContents(node); return range.getBoundingClientRect(); };
            const parts = rows.map((row) => ({
                row: row.getBoundingClientRect(),
                image: row.querySelector('img, svg').getBoundingClientRect(),
                name: boxOf(row.querySelector('.truncate > span')),
                quantity: [...row.querySelectorAll('span')].filter((span) => /^[\d,]+$/.test(span.textContent.trim())).map((span) => span.getBoundingClientRect())[0],
            }));
            const overlaps = (a, b) => a.left < b.right && a.right > b.left && a.top < b.bottom && a.bottom > b.top;

            return {
                images: new Set(parts.map(({ image }) => Math.round(image.left))).size,
                names: new Set(parts.map(({ name }) => Math.round(name.left))).size,
                quantities: parts.filter(({ quantity }) => quantity).length,
                covered: parts.filter(({ name, quantity }) => quantity && overlaps(name, quantity)).length,
                outside: parts.filter(({ row, quantity }) => quantity && (quantity.left < row.left || quantity.right > row.right)).length,
            };
        })()
        JS);
    snap($page, "character-assets-quantities-{$device}");

    expect($layout)->toBe(['images' => 1, 'names' => 1, 'quantities' => 5, 'covered' => 0, 'outside' => 0]);
})->with(['desktop', 'iphone']);

it('titles an item without a name with its type', function () {
    $character = actingAsCharacter();
    $location = Location::factory()->for(Station::factory(), 'locatable')->create();
    $ship = makeCharacterAsset($character, $location->location_id, $location->location_id);
    $attributes = ['location_flag' => 'Cargo', 'type_id' => $ship->type_id, 'quantity' => 1_234_567];
    makeCharacterAsset($character, $ship->item_id, $location->location_id, ['name' => null, ...$attributes]);
    makeCharacterAsset($character, $ship->item_id, $location->location_id, ['name' => 'Praetor Bay', ...$attributes]);
    $typeName = $ship->type->name;
    $rows = "[...document.querySelectorAll('main li')].filter((row) => row.innerText.includes('1,234,567'))";

    $page = visit(route('character.item', ['character_id' => $character->character_id, 'item_id' => $ship->item_id], false));
    $page->waitForText('Praetor Bay');
    waitUntil($page, "{$rows}.length === 2", 3000);

    // The title and, only below a name of its own, the type.
    $titles = $page->script("{$rows}.map((row) => [...row.querySelectorAll('.truncate')].map((line) => line.textContent.trim()))");
    expect($titles)->toEqualCanonicalizing([[$typeName], ['Praetor Bay', $typeName]]);
    $page->assertNoSmoke();
});

it('keeps the filters behind a button on a phone', function () {
    $character = actingAsCharacter();
    makeAssetLocations($character, 2);
    $button = "document.querySelector('[data-test=asset-filters]')";

    $page = deviceVisit('iphone', '/character/assets');
    waitUntil($page, "!! document.querySelector('#assets-body > *')");

    $page->assertScript(assetFilterFields(), 0);
    $page->assertScript(accessibleName($button), 'Filters');
    $page->assertScript("document.getElementById('assets-body').getBoundingClientRect().top < window.innerHeight / 2");

    openAssetFilters($page);
    $page->assertScript(assetFilterFields(), 4);
    expect(duplicateIds($page))->toBe([]);
    expect(sidewaysOverflow($page))->toBe([0, 0]);
    $page->assertNoSmoke();
});

it('shows the filters on the page of a desktop', function () {
    actingAsCharacter();

    $page = visit('/character/assets');
    $page->waitForText('Character Assets');

    $page->assertScript("['search', 'region-filter', 'system-filter', 'compact-view'].filter((id) => document.querySelector(`main #\${id}`)?.checkVisibility()).length", 4);
    $page->assertMissing('[data-test=asset-filters]');
});

it('keeps the filter button in reach and the scroll position while scrolling on a phone', function () {
    $character = actingAsCharacter();
    makeAssetLocations($character, 12);
    $button = "document.querySelector('[data-test=asset-filters]')";
    $scrollTop = "Math.round(document.querySelector('main').scrollTop)";

    $page = deviceVisit('iphone', '/character/assets');
    waitUntil($page, "document.querySelectorAll('#assets-body > *').length === 12");
    // A location shrinks when its items replace the placeholder, which moves the scroll position.
    $isLoading = <<<'JS'
        ((main) => [...document.querySelectorAll('#assets-body > *')].some((row) => row.querySelector('.animate-pulse')
            && row.getBoundingClientRect().bottom > main.top && row.getBoundingClientRect().top < main.bottom))(document.querySelector('main').getBoundingClientRect())
        JS;
    waitUntil($page, "! {$isLoading}", 4000);
    waitUntil($page, "(document.querySelector('main').scrollTo(0, 700), {$scrollTop} === 700 && ! {$isLoading})", 4000);

    waitUntil($page, isUncovered($button), 3000);
    $page->assertScript("{$button}.getBoundingClientRect().top - document.querySelector('main').getBoundingClientRect().top < 24");

    openAssetFilters($page);
    closeAssetFilters($page);

    $page->assertScript($scrollTop, 700);
    waitUntil($page, "document.activeElement === {$button}", 3000);
});

it('counts and clears the active filters on a phone', function () {
    $character = actingAsCharacter();
    [$locationA, $locationB] = makeAssetLocations($character, 2);
    $region = $locationA->locatable->system->region->name;
    $system = $locationA->locatable->system->name;
    $filterName = accessibleName("document.querySelector('[data-test=asset-filters]')").".replace(/\\s+/g, ' ')";
    $shows = fn (Location $location) => "document.getElementById('assets-body').innerText.includes(".json_encode($location->locatable->name).')';

    $page = deviceVisit('iphone', '/character/assets');
    $page->waitForText($locationB->locatable->name);

    openAssetFilters($page);
    $page->script("document.getElementById('compact-view').click()");
    waitUntil($page, "document.getElementById('compact-view').getAttribute('aria-checked') === 'true'", 3000);
    $page->assertScript($filterName, 'Filters');

    $page->type('region-filter', $region);
    $page->click("[role=option]:has-text(\"{$region}\")");
    waitUntil($page, "{$shows($locationA)} && ! {$shows($locationB)}");
    waitUntil($page, "{$filterName} === 'Filters, 1 active'", 3000);
    pressOnFocused($page, 'Escape');

    $page->type('system-filter', $system);
    $page->click("[role=option]:has-text(\"{$system}\")");
    waitUntil($page, "{$filterName} === 'Filters, 2 active'", 3000);
    pressOnFocused($page, 'Escape');

    $page->type('search', 'zzz');
    waitUntil($page, "{$filterName} === 'Filters, 3 active' && ! {$shows($locationA)}");

    $page->click('Clear all');
    waitUntil($page, "{$filterName} === 'Filters' && {$shows($locationA)} && {$shows($locationB)}");
    $page->assertScript("document.getElementById('search').value", '');
    // Compact view is a display option.
    $page->assertScript("document.getElementById('compact-view').getAttribute('aria-checked')", 'true');

    closeAssetFilters($page);
    $page->assertNoSmoke();
});

it('closes an open dropdown before the filter panel', function () {
    $character = actingAsCharacter();
    makeAssetLocations($character, 4);
    $dialog = "document.querySelector('[role=dialog]')";
    $options = "[...document.querySelectorAll('[role=option]')]";

    $page = deviceVisit('iphone', '/character/assets');
    waitUntil($page, "!! document.querySelector('#assets-body > *')");
    openAssetFilters($page);

    $page->click('#region-filter + button');
    waitUntil($page, "{$options}.length === 4", 3000);
    $covered = $page->script("{$options}.filter((option) => ! (".isUncovered('option').')).length');
    expect($covered)->toBe(0);

    pressOnFocused($page, 'Escape');
    waitUntil($page, "{$options}.length === 0", 3000);
    $page->assertScript("!! {$dialog}");

    pressOnFocused($page, 'Escape');
    waitUntil($page, "! {$dialog}", 3000);
    waitUntil($page, "document.activeElement === document.querySelector('[data-test=asset-filters]')", 3000);
});

it('keeps the filter values when the phone is rotated', function () {
    $character = actingAsCharacter();
    [$location] = makeAssetLocations($character, 2);
    $region = $location->locatable->system->region->name;

    $page = deviceVisit('iphone', '/character/assets');
    waitUntil($page, "!! document.querySelector('#assets-body > *')");
    openAssetFilters($page);
    $page->type('region-filter', $region);
    $page->click("[role=option]:has-text(\"{$region}\")");
    pressOnFocused($page, 'Escape');
    $page->type('search', 'abc');

    $page->resize(852, 393);
    waitUntil($page, "document.querySelector('main #search')?.value === 'abc'", 3000);
    $page->assertScript("document.querySelector('main').innerText.includes(".json_encode($region).')');
    $page->assertScript("! document.querySelector('[role=dialog]')");
    expect(duplicateIds($page))->toBe([]);

    $page->resize(393, 852);
    waitUntil($page, assetFilterFields().' === 0', 3000);
    $page->assertScript("! document.querySelector('[role=dialog]')");
    openAssetFilters($page);
    $page->assertScript("document.getElementById('search').value", 'abc');
});

it('keeps the filter when more locations load on scroll', function (string $device) {
    $character = actingAsCharacter();
    // Sorted by id, so without a filter the first page shows none of the matches.
    makeAssetLocations($character, 17, ['name' => 'Quafe Crate']);
    $matches = makeAssetLocations($character, 17, ['name' => 'Praetor Bay']);
    $rows = "[...document.querySelectorAll('#assets-body > *')]";
    $names = json_encode(array_map(fn (Location $location) => $location->locatable->name, $matches));

    $page = deviceVisit($device, '/character/assets');
    waitUntil($page, "{$rows}.length >= 15", 4000);
    openAssetFilters($page, $device);
    $page->type('search', 'praetor');
    waitUntil($page, "{$rows}.length === 15 && {$rows}.every((row) => {$names}.some((name) => row.innerText.includes(name)))", 4000);
    closeAssetFilters($page, $device);

    waitUntil($page, "(document.querySelector('main').scrollTo(0, 1e6), {$rows}.length > 15)", 4000);
    expect($page->script("{$rows}.filter((row) => ! {$names}.some((name) => row.innerText.includes(name))).length"))->toBe(0);
    $page->assertScript("{$rows}.length", 17);
})->with(['desktop', 'iphone']);

it('ignores the answer to an older filter that arrives last', function () {
    $character = actingAsCharacter();
    [$locationA] = makeAssetLocations($character, 2);
    $region = $locationA->locatable->system->region->name;
    $rows = "document.querySelectorAll('#assets-body > *').length";

    $page = visit('/character/assets');
    waitUntil($page, "{$rows} === 2", 4000);
    holdRequests($page, '^(?!.*search=zzz).*regions.*Partial-Data: assets');

    $page->type('region-filter', $region);
    $page->script('window.wasHeld = false');
    $page->click("[role=option]:has-text(\"{$region}\")");
    waitUntil($page, '(window.wasHeld ||= window.heldRequests.size === 1)', 4000);
    pressOnFocused($page, 'Escape');
    $page->type('search', 'zzz');
    waitUntil($page, "{$rows} === 0", 4000);

    releaseRequests($page);
    $page->assertScript($rows, 0);
});

it('starts at the top of the results after a filter change on a phone', function () {
    $character = actingAsCharacter();
    makeAssetLocations($character, 34, ['name' => 'Praetor Bay']);
    $rows = "document.querySelectorAll('#assets-body > *')";
    $gap = "Math.round({$rows}[0].getBoundingClientRect().top - document.querySelector('[data-test=asset-filters]').getBoundingClientRect().bottom)";

    $page = deviceVisit('iphone', '/character/assets');
    waitUntil($page, "(document.querySelector('main').scrollTo(0, 1e6), {$rows}.length === 34)", 4000);

    openAssetFilters($page);
    $page->type('search', 'praetor');
    waitUntil($page, "{$rows}.length < 34", 4000);
    closeAssetFilters($page);

    $page->assertScript("{$gap} >= 0 && {$gap} < 24");
    $page->assertScript("{$rows}.length", 15);
});

it('drops the next page of an older filter', function () {
    $character = actingAsCharacter();
    makeAssetLocations($character, 34, ['name' => 'Quafe Crate']);
    [$match] = makeAssetLocations($character, 1, ['name' => 'Praetor Bay']);
    $rows = "document.querySelectorAll('#assets-body > *')";

    $page = visit('/character/assets');
    waitUntil($page, "{$rows}.length >= 15", 4000);
    holdRequests($page, 'assets=[0-9].*Partial-Data: assets');
    $page->script('window.wasHeld = false');
    waitUntil($page, "(document.querySelector('main').scrollTo(0, 1e6), window.wasHeld ||= window.heldRequests.size === 1)", 4000);

    $page->type('search', 'praetor');
    waitUntil($page, "{$rows}.length === 1", 4000);

    releaseRequests($page);
    $page->assertScript("{$rows}.length", 1);
    $page->assertScript("document.getElementById('assets-body').innerText.includes(".json_encode($match->locatable->name).')');
});

it('drops a pending search when the user leaves the page', function () {
    actingAsCharacter();

    $page = visit('/character/assets');
    $page->waitForText('Character Assets');
    $page->script(<<<'JS'
        (() => {
            window.pageErrors = [];
            window.addEventListener('error', (event) => window.pageErrors.push(event.message));
            const search = document.getElementById('search');
            search.value = 'praetor';
            search.dispatchEvent(new Event('input', { bubbles: true }));
            document.querySelector('a[href$="/character/contacts"]').click();
        })()
        JS);
    waitUntil($page, "window.location.pathname === '/character/contacts'", 4000);
    $page->wait(0.8);

    expect($page->script('window.pageErrors'))->toBe([]);
    $page->assertScript('window.location.search', '');
});

it('loads the items of a location again when the filter changes during a request', function () {
    $character = actingAsCharacter();
    $location = Location::factory()->for(Station::factory(), 'locatable')->create();
    foreach (['Praetor Bay', 'Quafe Crate'] as $name) {
        $asset = makeCharacterAsset($character, $location->location_id, $location->location_id, ['name' => $name]);
        $asset->update(['root_item_id' => $asset->item_id]);
    }
    $showsBoth = "['Praetor Bay', 'Quafe Crate'].every((name) => document.getElementById('assets-body').innerText.includes(name))";

    $page = visit('/character/assets');
    waitUntil($page, $showsBoth, 4000);
    holdRequests($page, 'search=praetor.*items=1');

    $page->type('search', 'praetor');
    waitUntil($page, 'window.heldRequests.size === 1', 4000);
    $page->type('search', '');
    waitUntil($page, $showsBoth, 4000);

    releaseRequests($page);
    $page->assertScript($showsBoth);
});

it('loads no next page while a new filter is loading', function () {
    $character = actingAsCharacter();
    makeAssetLocations($character, 34, ['name' => 'Praetor Bay']);

    $page = visit('/character/assets');
    waitUntil($page, "document.querySelectorAll('#assets-body > *').length >= 15", 4000);
    holdRequests($page, 'search=praetor.*Partial-Data: assets');
    $page->type('search', 'praetor');
    waitUntil($page, 'window.heldRequests.size === 1', 4000);

    $page->script("document.querySelector('main').scrollTo(0, 1e6)");
    $page->wait(0.5);
    $page->assertScript('window.heldRequests.size', 1);

    releaseRequests($page);
    waitUntil($page, "(document.querySelector('main').scrollTo(0, 1e6), document.querySelectorAll('#assets-body > *').length === 34)", 4000);
});
