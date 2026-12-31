<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Contracts\ContractItem;
use Seatplus\Eveapi\Models\Universe\Group;
use Seatplus\Eveapi\Models\Universe\Location;
use Seatplus\Eveapi\Models\Universe\Station;
use Seatplus\Eveapi\Models\Universe\Type;

require_once __DIR__.'/helpers.php';

/*
 * Character contracts browser tests — run against the real assembled core app.
 *
 * Covers the modernized contracts view: per-character Inertia <InfiniteScroll> over a
 * scroll prop (contracts_<id>), and the assignee/acceptor entity blocks that resolve
 * asynchronously via the (axios/Ziggy-free) resolve.id + EveImage fetch path. A user
 * always sees their OWN characters' contracts, so no permission is granted.
 * Provisioning comes from the suite helper actingAsCharacter() (core tests/Pest.php).
 */

uses(RefreshDatabase::class);

it('merges the next contracts page in on scroll', function (string $device) {
    $character = actingAsCharacter();

    // 40 contracts → several paginator pages (default 15/page) for the contracts_<id> prop.
    makeCharacterContracts($character, 40);

    $rows = "#contracts-body-{$character->character_id} > *";

    $page = deviceVisit($device, '/character/contracts');
    $page->assertNoSmoke();
    $page->waitForText('Character Contracts');

    // The rows load after the page.
    $page->assertScript("document.querySelectorAll('{$rows}').length > 0");
    $before = (int) $page->script("document.querySelectorAll('{$rows}').length");
    expect($before)->toBeGreaterThan(0);

    // Re-scroll the list's own container to the bottom on every poll (comma expression)
    // so InfiniteScroll's end trigger fires; passes once the next page has merged in.
    $page->assertScript("(document.getElementById('contracts-body-{$character->character_id}').closest('.overflow-y-auto').scrollTo(0, 1e6), document.querySelectorAll('{$rows}').length > {$before})");

    snap($page, "character-contracts-infinite-scroll-{$device}");
})->with(['desktop', 'iphone']);

it('renders both the assignee and the acceptor for an accepted contract', function (string $device) {
    $character = actingAsCharacter();

    // A second, distinct character to act as the acceptor. A factory character carries its
    // own CharacterAffiliation, so resolve.id returns it offline (no ESI in the browser).
    $acceptor = CharacterInfo::factory()->create(['character_id' => realCharacterId()]);

    // Accepted contracts assigned to the main character but accepted by someone else — the
    // AssigneeComponent then renders a second entity block (acceptor_id !== 0 and != assignee).
    makeCharacterContracts($character, 3, [
        'acceptor_id' => $acceptor->character_id,
        'status' => 'in_progress',
    ]);

    $page = deviceVisit($device, '/character/contracts');
    $page->assertNoSmoke();
    $page->waitForText('Character Contracts');

    // The row entity blocks resolve asynchronously (IntersectionObserver → resolve.id →
    // EveImage). waitForText polls until both the assignee (the character itself) and the
    // acceptor blocks have loaded and rendered their names/images — i.e. give the images a
    // moment before asserting/screenshotting.
    $page->waitForText($character->name);
    $page->waitForText($acceptor->name);

    snap($page, "character-contracts-assignee-acceptor-{$device}");
})->with(['desktop', 'iphone']);

it('shows the corporation as issuer of a corporation contract', function (string $device) {
    $character = actingAsCharacter();

    makeCharacterContracts($character, 1, [
        'for_corporation' => true,
        // The character's own corporation resolves from the database, without a live ESI call.
        'issuer_corporation_id' => $character->corporation->corporation_id,
        // Without an assignee, the corporation can only appear as issuer.
        'assignee_id' => 0,
    ]);

    $page = deviceVisit($device, '/character/contracts');
    $page->assertNoSmoke();
    $page->waitForText('Character Contracts');
    $page->assertScript("[...document.querySelectorAll('#contracts-body-{$character->character_id} h3')].some((name) => name.textContent.trim() === ".json_encode($character->corporation->name).')');

    snap($page, "character-contracts-corporation-issuer-{$device}");
})->with(['desktop', 'iphone']);

it('renders a contracts list for every character the user owns', function (string $device) {
    $mainCharacter = actingAsCharacter();
    $secondCharacter = attachOwnedCharacter($mainCharacter);

    // A handful of contracts per owned character so each list renders. The page emits one
    // contracts_<id> scroll prop / list per owned character, so both bodies must be present
    // — a single-character render would only emit the main character's.
    collect([$mainCharacter, $secondCharacter])
        ->each(fn (CharacterInfo $character) => makeCharacterContracts($character, 5));

    $page = deviceVisit($device, '/character/contracts');
    $page->assertNoSmoke();
    $page->waitForText('Character Contracts');

    $page->assertPresent("#contracts-body-{$mainCharacter->character_id}");
    $page->assertPresent("#contracts-body-{$secondCharacter->character_id}");

    snap($page, "character-contracts-multiple-characters-{$device}");
})->with(['desktop', 'iphone']);

it('lists the included and the requested items of a contract', function (string $device) {
    $character = actingAsCharacter();
    $contract = makeCharacterContracts($character, 1)->first();

    foreach (['Given Item' => true, 'Wanted Item' => false] as $name => $isIncluded) {
        ContractItem::factory()->create([
            'contract_id' => $contract->contract_id,
            'type_id' => Type::factory()->state(['group_id' => Group::factory(), 'name' => $name]),
            'is_included' => $isIncluded,
        ]);
    }

    $page = deviceVisit($device, '/character/contracts');
    $page->waitForText('Character Contracts');
    $page->assertPresent("#contracts-body-{$character->character_id} a[href*='/contract/']");
    $page->script("document.querySelector('#contracts-body-{$character->character_id} a[href*=\"/contract/\"]').click()");
    $page->waitForText('Contract Details');

    $page->assertScript('/Requested Items\\s+Wanted Item[^]*Included Items\\s+Given Item/.test(document.querySelector("[role=dialog]")?.innerText.replace(/\\n\\d+\\n/g, "\\n"))');
    $page->assertNoSmoke();
    snap($page, "character-contracts-items-{$device}");
})->with(['desktop', 'iphone']);

it('shows readable contract values', function (string $device, string $status, string $type, string $readableStatus, string $readableType) {
    $character = actingAsCharacter();
    makeCharacterContracts($character, 1, ['status' => $status, 'type' => $type]);
    $row = "document.querySelector('#contracts-body-{$character->character_id} > *')";

    $page = deviceVisit($device, '/character/contracts');
    waitUntil($page, "!! {$row}");

    $text = $page->script("{$row}.innerText");
    expect($text)->toContain($readableStatus)->toContain($readableType)
        ->not->toContain($status)
        ->not->toContain($type);
})->with(['desktop', 'iphone'])->with([
    'item exchange in progress' => ['in_progress', 'item_exchange', 'In progress', 'Item exchange'],
    'finished courier contract' => ['finished_issuer', 'courier', 'Finished issuer', 'Courier'],
]);

it('shows the amounts of a contract with thousands separators', function (string $device) {
    $character = actingAsCharacter();
    makeCharacterContracts($character, 1, [
        'type' => 'courier',
        'price' => 1_234_567,
        'reward' => 2_345_678,
        'collateral' => 3_456_789,
        'volume' => 4_567_890,
    ]);
    $row = "document.querySelector('#contracts-body-{$character->character_id} > *')";

    $page = deviceVisit($device, '/character/contracts');
    waitUntil($page, "!! {$row}");

    expect($page->script("{$row}.innerText"))
        ->toContain('1,234,567')
        ->toContain('2,345,678')
        ->toContain('3,456,789')
        ->toContain('4,567,890');
})->with(['desktop', 'iphone']);

it('does not mark a price of zero as an error', function () {
    $character = actingAsCharacter();
    makeCharacterContracts($character, 1, ['type' => 'item_exchange', 'price' => 0, 'reward' => 5_000]);
    $textColors = fn (string $hook): string => <<<JS
        [...new Set([document.querySelector('[data-test="{$hook}"]')]
            .flatMap((element) => [element, ...element.querySelectorAll('*')])
            .filter((element) => [...element.childNodes].some((node) => node.nodeType === Node.TEXT_NODE && node.textContent.trim() !== ''))
            .map((element) => getComputedStyle(element).color))]
        JS;

    $page = visit('/character/contracts');
    waitUntil($page, "document.querySelector('[data-test=\"contract-price\"]') !== null && document.querySelector('[data-test=\"contract-reward\"]') !== null", 5000);

    expect($page->script($textColors('contract-price')))->not->toBeEmpty()
        ->toBe($page->script($textColors('contract-reward')));
});

it('shows the names and details of a contract in full on a phone', function (int $width) {
    $character = actingAsCharacter();
    $character->forceFill(['name' => 'Bartholomew Featherstonehaugh I'])->save();
    // EVE allows 50 characters.
    $character->corporation->forceFill(['name' => 'Honourable Corporation Of Interstellar Merchantmen'])->save();
    $assignee = CharacterInfo::factory()->create(['character_id' => realCharacterId(), 'name' => 'Wilhelmina Featherstonehaugh II']);
    $locationId = fn (string $station): int => Location::factory()
        ->for(Station::factory()->state(['name' => $station]), 'locatable')
        ->create()
        ->location_id;
    makeCharacterContracts($character, 1, [
        'assignee_id' => $assignee->character_id,
        'start_location_id' => $locationId('Jita IV - Moon 4 - Caldari Navy Assembly Plant'),
        'end_location_id' => $locationId('Amarr VIII (Oris) - Emperor Family Academy'),
        'type' => 'courier',
        'status' => 'finished_contractor',
        'title' => 'Hauling of minerals from the market hub to the home station',
        'price' => 1_234_567_890,
        'reward' => 2_345_678_901,
        'collateral' => 3_456_789_012,
        'volume' => 860_000,
    ]);
    $row = "document.querySelector('#contracts-body-{$character->character_id} > *')";

    $page = deviceVisit('iphone', '/character/contracts')->resize($width, 852);
    waitUntil($page, "!! {$row}");
    waitUntil($page, "({$row}.scrollIntoView(), {$row}.innerText.includes('Bartholomew') && {$row}.innerText.includes('Wilhelmina'))");
    snap($page, "character-contracts-long-values-{$width}");

    expect(cutTexts($page, $row, [
        'Bartholomew Featherstonehaugh I',
        'Wilhelmina Featherstonehaugh II',
        'Honourable Corporation Of Interstellar Merchantmen',
        'Hauling of minerals from the market hub to the home station',
        'Jita IV - Moon 4 - Caldari Navy Assembly Plant',
        'Amarr VIII (Oris) - Emperor Family Academy',
        '1,234,567,890',
        '2,345,678,901',
        '3,456,789,012',
        '860,000',
    ]))->toBe([]);

    $layout = $page->script(<<<'JS'
        (() => {
            const rows = [...document.querySelectorAll('[data-test="contract-row"]')];
            const parties = rows.flatMap((row) => [...row.querySelectorAll('[data-test="contract-party"]')]);

            return {
                rows: rows.length,
                parties: parties.length,
                beyondTheRow: rows.flatMap((row) => [...row.querySelectorAll('*')]
                    .filter((element) => element.getBoundingClientRect().right > row.getBoundingClientRect().right + 1)
                    .map((element) => element.outerHTML.slice(0, 120))),
                clippedParties: parties
                    .filter((party) => party.clientWidth === 0 || party.scrollWidth > party.clientWidth)
                    .map((party) => party.textContent.trim()),
            };
        })()
        JS);
    expect($layout)->toBe(['rows' => 1, 'parties' => 2, 'beyondTheRow' => [], 'clippedParties' => []]);
})->with([320, 393]);

it('keeps the button of a contract in the same row as its amounts', function () {
    $character = actingAsCharacter();
    ContractItem::factory()->create([
        'contract_id' => makeCharacterContracts($character, 1)->first()->contract_id,
        'type_id' => Type::factory()->state(['group_id' => Group::factory()]),
    ]);
    $row = "document.querySelector('#contracts-body-{$character->character_id} > *')";

    $page = visit('/character/contracts');
    waitUntil($page, "!! {$row}?.querySelector('a[href*=\"/contract/\"]')");

    expect($page->script(<<<JS
        (() => {
            const button = {$row}.querySelector('a[href*="/contract/"]').getBoundingClientRect();
            const amounts = {$row}.querySelector('dl').parentElement.getBoundingClientRect();

            return {
                sharesTheRow: button.top < amounts.bottom && button.bottom > amounts.top,
                isBesideTheAmounts: button.left >= amounts.right,
                isInsideTheRow: button.right <= {$row}.getBoundingClientRect().right,
            };
        })()
        JS))->toBe(['sharesTheRow' => true, 'isBesideTheAmounts' => true, 'isInsideTheRow' => true]);
});

it('keeps the parties of a contract readable in the table', function (int $width) {
    $character = actingAsCharacter();
    $character->forceFill(['name' => 'Sylvara Dunmorrow II'])->save();
    $character->corporation->forceFill(['name' => 'Helix Meridian Logistics'])->save();
    $character->alliance->forceFill(['name' => 'Meridian Accord'])->save();
    makeCharacterContracts($character, 1, ['type' => 'courier', 'price' => 1_284_650_300, 'collateral' => 1_284_650_300]);
    $parties = "[...document.querySelectorAll('[data-test=contract-party]')]";

    $page = visit('/character/contracts')->resize($width, 900);
    waitUntil($page, "{$parties}.filter((party) => party.innerText.includes('Sylvara Dunmorrow II') && party.innerText.includes('Helix Meridian Logistics')).length === 2");

    $lines = '((element) => Math.round(element.scrollHeight / parseFloat(getComputedStyle(element).lineHeight)))';
    expect($page->script("{$parties}.map((party) => {$lines}(party.querySelector('h3')))"))->toBe([1, 1])
        ->and($page->script("{$parties}.map((party) => {$lines}(party.querySelector('h3 + p')))"))->toBe([1, 1])
        ->and($page->script("(({ columns }) => columns.every(([header, cell]) => header === 0 || Math.abs(header - cell) <= 1))({ columns: [...document.querySelector('[data-test=contract-row]').children].map((cell, index) => [document.querySelector('[id^=contracts-body]').previousElementSibling.children[index].getBoundingClientRect().left, cell.getBoundingClientRect().left]) })"))->toBeTrue()
        ->and(sidewaysOverflow($page))->toBe([0, 0]);
    snap($page, "character-contracts-parties-{$width}");
})->with([1024, 1100, 1220, 1280, 1728]);

it('shows a contract as issuer, assignee and one block of details', function (string $type, int $maxHeight, array $lines) {
    $character = actingAsCharacter();
    $character->forceFill(['name' => 'Joreth Amsakir'])->save();
    $character->corporation->forceFill(['name' => 'Helix Meridian Logistics'])->save();
    $locationId = fn (string $station): int => Location::factory()
        ->for(Station::factory()->state(['name' => $station]), 'locatable')
        ->create()
        ->location_id;
    makeCharacterContracts($character, 1, [
        'type' => $type,
        'title' => 'Doctrine Drake, fitted',
        'start_location_id' => $locationId('Jita IV - Moon 4 - Caldari Navy Assembly Plant'),
        'end_location_id' => $locationId('Hek VIII - Moon 12 - Boundless Creation Factory'),
        'price' => $type === 'courier' ? 0 : 98_500_000,
        'reward' => $type === 'courier' ? 9_500_000 : 0,
        'collateral' => $type === 'courier' ? 120_000_000 : 0,
        'volume' => 252_000,
    ]);
    $row = "document.querySelector('[data-test=contract-row]')";

    $page = visit('/character/contracts')->resize(1280, 900);
    waitUntil($page, "[...document.querySelectorAll('[data-test=contract-party]')].filter((party) => party.innerText.includes('Helix Meridian Logistics')).length === 2");

    $layout = $page->script(<<<JS
        (() => {
            const cells = [...{$row}.children];
            const textLines = new Map();
            const walker = document.createTreeWalker(cells[2], NodeFilter.SHOW_TEXT);
            while (walker.nextNode()) {
                const range = document.createRange();
                range.selectNodeContents(walker.currentNode);
                const box = range.getBoundingClientRect();
                const text = walker.currentNode.textContent.trim();
                if (! text || walker.currentNode.parentElement.closest('.sr-only') || box.height === 0) continue;
                // Where the amounts wrap depends on the font.
                const line = walker.currentNode.parentElement.closest('dl') ? 'amounts' : [...textLines.keys()].find((middle) => Math.abs(middle - (box.top + box.bottom) / 2) < 6) ?? (box.top + box.bottom) / 2;
                textLines.set(line, [...(textLines.get(line) ?? []), text]);
            }

            return {
                headers: [...document.querySelector('[id^=contracts-body]').previousElementSibling.children].map((header) => header.textContent.trim()),
                parties: cells.slice(0, 2).map((cell) => cell.querySelectorAll('[data-test=contract-party]').length),
                lines: [...textLines.values()].map((texts) => texts.join(' ')),
            };
        })()
        JS);
    expect($layout)->toBe(['headers' => ['Issuer', 'Assignee', 'Details', 'Content'], 'parties' => [1, 1], 'lines' => $lines])
        ->and($page->script("{$row}.getBoundingClientRect().height"))->toBeLessThanOrEqual($maxHeight);
})->with([
    'item exchange' => ['item_exchange', 100, [
        'Item exchange Outstanding Doctrine Drake, fitted',
        'Jita IV - Moon 4 - Caldari Navy Assembly Plant',
        'Price 98,500,000 Volume 252,000 m³',
    ]],
    'courier' => ['courier', 148, [
        'Courier Outstanding Doctrine Drake, fitted',
        'From Jita IV - Moon 4 - Caldari Navy Assembly Plant',
        'To Hek VIII - Moon 12 - Boundless Creation Factory',
        'Reward 9,500,000 Collateral 120,000,000 Volume 252,000 m³',
    ]],
]);

it('hides only the price of zero of a courier contract', function (string $type, int $price, ?string $shown) {
    $character = actingAsCharacter();
    makeCharacterContracts($character, 1, ['type' => $type, 'price' => $price, 'reward' => 5_000]);

    $page = visit('/character/contracts');
    waitUntil($page, "document.querySelector('[data-test=contract-reward]') !== null");

    expect($page->script("document.querySelector('[data-test=contract-price] dd')?.textContent.trim() ?? null"))->toBe($shown);
})->with([
    'courier without a price' => ['courier', 0, null],
    'courier with a price' => ['courier', 1_500, '1,500'],
    'item exchange without a price' => ['item_exchange', 0, '0'],
]);

it('names the alliance of the parties only in the details of a contract', function () {
    $character = actingAsCharacter();
    $character->corporation->forceFill(['name' => 'Helix Meridian Logistics'])->save();
    $character->alliance->forceFill(['name' => 'Meridian Accord'])->save();
    ContractItem::factory()->create([
        'contract_id' => makeCharacterContracts($character, 1)->first()->contract_id,
        'type_id' => Type::factory()->state(['group_id' => Group::factory()]),
    ]);
    $subTexts = fn (string $container): string => "[...document.querySelectorAll('{$container} [data-test=contract-party] h3 + p')].map((text) => text.textContent.trim())";

    $page = visit('/character/contracts');
    waitUntil($page, "{$subTexts('[data-test=contract-row]')}.length === 2");
    expect($page->script($subTexts('[data-test=contract-row]')))->toBe(['Helix Meridian Logistics', 'Helix Meridian Logistics']);

    $page->script("document.querySelector('[data-test=contract-row] a[href*=\"/contract/\"]').click()");
    waitUntil($page, "{$subTexts('[role=dialog]')}.length === 2");
    expect($page->script($subTexts('[role=dialog]')))
        ->toBe(['Helix Meridian Logistics | Meridian Accord', 'Helix Meridian Logistics | Meridian Accord']);
});

it('wraps an unbroken title of a contract inside its row', function (string $device) {
    $character = actingAsCharacter();
    $title = str_repeat('Unbroken', 25);
    makeCharacterContracts($character, 1, ['title' => $title]);
    $row = "document.querySelector('[data-test=contract-row]')";

    $page = deviceVisit($device, '/character/contracts');
    waitUntil($page, "!! {$row}");

    expect(cutTexts($page, $row, [$title]))->toBe([])
        ->and($page->script("{$row}.scrollWidth <= {$row}.clientWidth"))->toBeTrue()
        ->and(sidewaysOverflow($page))->toBe([0, 0]);
})->with(['desktop', 'iphone']);

it('shows the parties of a contract above its details in a narrow list', function (int $width, bool $hasPortraits) {
    $character = actingAsCharacter();
    ContractItem::factory()->create([
        'contract_id' => makeCharacterContracts($character, 1)->first()->contract_id,
        'type_id' => Type::factory()->state(['group_id' => Group::factory()]),
    ]);

    $page = visit('/character/contracts')->resize($width, 844);
    waitUntil($page, "document.querySelectorAll('[data-test=contract-row] [data-test=contract-party] h3').length === 2");

    expect($page->script(<<<'JS'
        (() => {
            const row = document.querySelector('[data-test=contract-row]');
            const [issuer, assignee, details, button] = [...row.children].map((cell) => cell.getBoundingClientRect());

            return {
                portraits: [...row.querySelectorAll('[data-test=contract-party]')].map((party) => party.querySelector('h3').parentElement.previousElementSibling.checkVisibility()),
                partiesFirst: Math.max(issuer.bottom, assignee.bottom) <= details.top + 1,
                issuerFirst: issuer.top < assignee.top || issuer.left < assignee.left,
                buttonLast: details.bottom <= button.top + 1,
                buttonName: row.querySelector('a[href*="/contract/"]').textContent.trim(),
            };
        })()
        JS))->toBe(['portraits' => [$hasPortraits, $hasPortraits], 'partiesFirst' => true, 'issuerFirst' => true, 'buttonLast' => true, 'buttonName' => 'Open contract']);

    $page->script("document.querySelector('[data-test=contract-row] a[href*=\"/contract/\"]').click()");
    $page->waitForText('Contract Details');
})->with([[390, false], [768, true]]);
