<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Universe\Type;
use Seatplus\Eveapi\Models\Wallet\WalletJournal;
use Seatplus\Eveapi\Models\Wallet\WalletTransaction;

require_once __DIR__.'/helpers.php';

/*
 * Character wallet browser tests — run against the real assembled core app.
 *
 * Covers the modernized wallet view: journal + transaction infinite scroll (Inertia
 * <InfiniteScroll> over scroll props) and the prop-fed ref_type filter. No permission
 * is granted — a user always sees their OWN character's wallet. Provisioning comes from
 * the suite helper actingAsCharacter() (tests/Browser/helpers.php).
 */

uses(RefreshDatabase::class);

it('merges the next journal and transaction pages in on scroll', function (string $device) {
    $character = actingAsCharacter();

    // 40 journal + 40 transaction rows, 6h apart (adjacent entries never more than a
    // day apart), spanning several paginator pages (default 15/page).
    WalletJournal::factory()
        ->count(40)
        ->sequence(fn ($sequence) => ['date' => now()->subHours($sequence->index * 6)])
        ->create([
            'wallet_journable_id' => $character->character_id,
            'wallet_journable_type' => CharacterInfo::class,
        ]);

    WalletTransaction::factory()
        ->count(40)
        ->sequence(fn ($sequence) => ['date' => now()->subHours($sequence->index * 6)])
        ->create([
            'wallet_transactionable_id' => $character->character_id,
            'wallet_transactionable_type' => CharacterInfo::class,
        ]);

    // Scroll a list's own container to the bottom → InfiniteScroll's end trigger fires
    // and merges the next page. assertScript auto-polls until the row count grows, so
    // there's no fixed-wait timing assumption.
    $assertScrollMerges = function ($page, string $bodyId) {
        $rows = "#{$bodyId} > li";
        $page->assertScript("document.querySelectorAll('{$rows}').length > 0");
        $before = (int) $page->script("document.querySelectorAll('{$rows}').length");
        expect($before)->toBeGreaterThan(0);

        // Re-scroll to the bottom on every poll (comma expression) so the observer
        // reliably fires even if layout hadn't settled on the first attempt; passes
        // once the next page has merged in.
        $page->assertScript("(document.getElementById('{$bodyId}').closest('.overflow-y-auto').scrollTo(0, 1e6), document.querySelectorAll('{$rows}').length > {$before})");
    };

    $page = deviceVisit($device, '/character/wallets');
    $page->assertNoSmoke();
    $page->assertSee('Journal');
    $page->assertSee('Transaction');
    $page->waitForText('Journal');

    $assertScrollMerges($page, "journal-body-{$character->character_id}");
    $assertScrollMerges($page, "transaction-body-{$character->character_id}");

    snap($page, "character-wallet-infinite-scroll-{$device}");
})->with(['desktop', 'iphone']);

it('filters the wallet journal by ref_type (and resets, not merges)', function (string $device) {
    $character = actingAsCharacter();

    // 30 player_donation (newest) + 3 bounty (oldest), 6h apart. So the unfiltered
    // first page is all player_donation; filtering to bounty must surface exactly 3.
    WalletJournal::factory()
        ->count(30)
        ->sequence(fn ($sequence) => ['date' => now()->subHours($sequence->index * 6)])
        ->create([
            'wallet_journable_id' => $character->character_id,
            'wallet_journable_type' => CharacterInfo::class,
            'ref_type' => 'player_donation',
        ]);

    WalletJournal::factory()
        ->count(3)
        ->sequence(fn ($sequence) => ['date' => now()->subHours((30 + $sequence->index) * 6)])
        ->create([
            'wallet_journable_id' => $character->character_id,
            'wallet_journable_type' => CharacterInfo::class,
            'ref_type' => 'bounty',
        ]);

    $rows = "#journal-body-{$character->character_id} > li";

    $page = deviceVisit($device, '/character/wallets');
    $page->assertNoSmoke();
    $page->assertSee('Journal');
    $page->assertCount($rows, 15); // first page of 33, all player_donation

    // Drive the real filter: type into the WalletFilter input and pick the "bounty" option.
    // The options come from the ref_types page prop (no autosuggest endpoint — no axios/Ziggy).
    $page->type('wallet-ref-type-filter', 'bounty');
    $page->waitForText('bounty');
    $page->click('bounty');

    // Filtered + reset: only the 3 bounty rows remain (not 15 + merged).
    $page->assertCount($rows, 3);
    snap($page, "character-wallet-filter-{$device}");
})->with(['desktop', 'iphone']);

it('renders a wallet card for every character the user owns', function (string $device) {
    $mainCharacter = actingAsCharacter();
    $secondCharacter = attachOwnedCharacter($mainCharacter);

    // A handful of journal rows per character so each card's list renders. The page
    // renders one wallet (its own journal_<id> scroll prop / list) per owned character,
    // so both journal bodies must be present — a single-character render would only
    // emit the main character's.
    collect([$mainCharacter, $secondCharacter])
        ->each(fn (CharacterInfo $character) => WalletJournal::factory()
            ->count(5)
            ->sequence(fn ($sequence) => ['date' => now()->subHours($sequence->index * 6)])
            ->create([
                'wallet_journable_id' => $character->character_id,
                'wallet_journable_type' => CharacterInfo::class,
            ]));

    $page = deviceVisit($device, '/character/wallets');
    $page->assertNoSmoke();
    $page->waitForText('Journal');

    $page->assertPresent("#journal-body-{$mainCharacter->character_id}");
    $page->assertPresent("#journal-body-{$secondCharacter->character_id}");

    snap($page, "character-wallet-multiple-characters-{$device}");
})->with(['desktop', 'iphone']);

it('offers to load a failed list again without losing the others', function () {
    $character = actingAsCharacter();

    WalletJournal::factory()->create([
        'wallet_journable_id' => $character->character_id,
        'wallet_journable_type' => CharacterInfo::class,
    ]);
    WalletTransaction::factory()->create([
        'wallet_transactionable_id' => $character->character_id,
        'wallet_transactionable_type' => CharacterInfo::class,
    ]);

    $isBroken = true;
    WalletTransaction::retrieved(function () use (&$isBroken) {
        throw_if($isBroken, RuntimeException::class, 'broken transaction');
    });

    $page = visit('/character/wallets');
    $page->waitForText('This could not be loaded.');
    $page->assertCount("#journal-body-{$character->character_id} > li", 1);
    snap($page, 'character-wallet-failed-list');

    $isBroken = false;
    $page->click('Try again');
    $page->assertCount("#transaction-body-{$character->character_id} > li", 1);
    $page->assertDontSee('This could not be loaded.');
});

it('stacks the wallet cards in one column on a phone', function () {
    $character = actingAsCharacter();

    $page = deviceVisit('iphone', '/character/wallets');
    $page->waitForText('Journal');
    $journal = "document.getElementById('journal-body-{$character->character_id}')";
    waitUntil($page, "{$journal} !== null");

    snap($page, 'character-wallet-columns-iphone');
    expect(gridColumnCount($page, $journal))->toBe(1);
});

it('requests the missing scopes and returns to the page when the user fixes them', function () {
    $character = actingAsCharacter();

    $page = visit('/character/wallets')->assertSee('Character Wallets');

    $link = $page->script("[...document.querySelectorAll('a')].find((a) => a.innerText.trim() === 'Fix').getAttribute('href')");
    parse_str((string) parse_url($link, PHP_URL_QUERY), $query);

    expect(parse_url($link, PHP_URL_PATH))->toBe("/auth/eve/sso/{$character->character_id}/step_up")
        ->and($query)->toBe(['add_scopes' => 'esi-wallet.read_character_wallet.v1', 'redirect' => '/character/wallets']);
});

it('shows which header button has the keyboard focus', function (string $label) {
    $character = actingAsCharacter();

    $page = visit('/character/wallets');
    waitUntil($page, "document.getElementById('journal-body-{$character->character_id}') !== null");

    $button = buttonLabelled($label);
    $indicator = visibleOutlineAndShadow($button);
    $unfocused = $page->script($indicator);

    tabTo($page, $button);

    // The ring may fade in.
    waitUntil($page, "{$indicator} !== ".json_encode($unfocused), 2000);
})->with(['Select Character', 'Update']);

it('aligns the first header button with the page title on a phone', function () {
    actingAsCharacter();

    $page = deviceVisit('iphone', '/character/wallets');
    $page->assertSee('Character Wallets');

    $offset = $page->script('('.buttonLabelled('Select Character').").getBoundingClientRect().left - [...document.querySelectorAll('h1')].find((title) => title.textContent.includes('Character Wallets')).getBoundingClientRect().left");

    expect(abs($offset))->toBeLessThanOrEqual(1);
});

it('never cuts off the digits of a large amount', function (int $width) {
    $character = actingAsCharacter();

    WalletJournal::factory()->create([
        'wallet_journable_id' => $character->character_id,
        'wallet_journable_type' => CharacterInfo::class,
        'amount' => 123456789012.34,
        'balance' => 987654321098.76,
    ]);
    WalletTransaction::factory()->create([
        'wallet_transactionable_id' => $character->character_id,
        'wallet_transactionable_type' => CharacterInfo::class,
        'unit_price' => 123456789012.34,
        'quantity' => 1,
    ]);

    $page = visit('/character/wallets')->resize($width, 900);
    $cells = "[...document.querySelectorAll('[id$=\"-body-{$character->character_id}\"] > li > .tabular-nums')]";
    waitUntil($page, "{$cells}.length === 3");

    expect($page->script("{$cells}.filter((cell) => cell.scrollWidth > cell.clientWidth).map((cell) => cell.innerText)"))->toBe([]);
})->with(['phone' => 375, 'tablet with sidebar' => 768]);

/**
 * The words in $elements (a JS expression) that continue on a second line or that are cut off.
 * A hyphen between letters ends a word, a minus sign does not.
 *
 * @return list<string>
 */
function brokenWords(mixed $page, string $elements): array
{
    return $page->script(<<<JS
        {$elements}.flatMap((element) => {
            const walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT);
            const broken = [];
            while (walker.nextNode()) {
                const node = walker.currentNode;
                for (const match of node.textContent.matchAll(/[^\\s-]+-?|-\\S+/g)) {
                    const range = document.createRange();
                    range.setStart(node, match.index);
                    range.setEnd(node, match.index + match[0].length);
                    const lines = new Set([...range.getClientRects()].map((box) => Math.round(box.top)));
                    const word = range.getBoundingClientRect();
                    const cell = element.getBoundingClientRect();
                    if (lines.size === 0 || node.parentElement.closest('.sr-only')) continue;
                    if (lines.size > 1 || word.right > cell.right + 1 || word.left < cell.left - 1) broken.push(match[0]);
                }
            }

            return broken;
        })
        JS);
}

it('never breaks an amount, a date or a type of the wallet lists', function (int $width, string $locale, float $value, string $amount) {
    $character = actingAsCharacter();
    auth()->user()->update(['locale' => $locale]);

    foreach (['transaction_tax', 'achievement_milestone_reward', 'infrastructure_hub_maintenance'] as $index => $refType) {
        WalletJournal::factory()->create([
            'wallet_journable_id' => $character->character_id,
            'wallet_journable_type' => CharacterInfo::class,
            'date' => now()->subSeconds($index),
            'ref_type' => $refType,
            'amount' => -$value,
            'balance' => $value,
        ]);
    }
    WalletTransaction::factory()->create([
        'wallet_transactionable_id' => $character->character_id,
        'wallet_transactionable_type' => CharacterInfo::class,
        'date' => now(),
        'unit_price' => $value,
        'quantity' => 1,
        'type_id' => Type::factory()->create(['name' => 'Caldari Navy Antimatter Charge M']),
    ]);

    $page = visit('/character/wallets')->resize($width, 900);
    $cells = "[...document.querySelectorAll('[id$=\"-body-{$character->character_id}\"] > li > *')]";
    waitUntil($page, "{$cells}.filter((cell) => cell.innerText.includes('{$amount}')).length === 7", 4000);

    $columns = "['journal', 'transaction'].map((list) => document.getElementById(`\${list}-body-{$character->character_id}`)).map((list) => [list.closest('[scroll-region]').firstElementChild, list.firstElementChild].map((row) => getComputedStyle(row)))";

    expect(brokenWords($page, $cells))->toBe([])
        ->and($page->script("{$columns}.every(([header, row]) => header.display === 'none' || header.gridTemplateColumns === row.gridTemplateColumns)"))->toBeTrue();
    snap($page, "wallet-lists-{$locale}-{$width}-".strlen($amount));
})->with([360, 375, 768, 1024, 1280, 1366, 1440, 1728])->with([
    'English' => ['en', 1_000_000_000_000.25, '1,000,000,000,000.'],
    'German' => ['de', 1_000_000_000_000.25, '1.000.000.000.000,'],
    'ordinary amount' => ['en', 1_284_650_300.0, '1,284,650,300'],
]);

/** Opens the wallets of $character with 15 of 16 donations and the only bounty on a later page. */
function visitWalletWithBounty(CharacterInfo $character): mixed
{
    WalletJournal::factory()
        ->count(17)
        ->sequence(fn ($sequence) => [
            'date' => now()->subHours($sequence->index * 6),
            'ref_type' => $sequence->index === 16 ? 'bounty' : 'player_donation',
        ])
        ->create([
            'wallet_journable_id' => $character->character_id,
            'wallet_journable_type' => CharacterInfo::class,
        ]);

    $page = visit('/character/wallets');
    waitUntil($page, "document.querySelectorAll('#journal-body-{$character->character_id} > li').length === 15");

    return $page;
}

const WALLET_FILTER = "document.getElementById('wallet-ref-type-filter')";

const WALLET_FILTER_OPTIONS = "[...document.querySelectorAll('[role=option]')].map((option) => option.innerText.trim()).join()";

it('filters the wallet journal with the keyboard', function () {
    $character = actingAsCharacter();
    $page = visitWalletWithBounty($character);

    tabToWithVisibleFocus($page, WALLET_FILTER);
    $page->assertScript(WALLET_FILTER.".getAttribute('role')", 'combobox');
    $page->assertScript(WALLET_FILTER.".getAttribute('aria-expanded')", 'false');

    $page->typeSlowly('wallet-ref-type-filter', 'boun', 20);
    waitUntil($page, WALLET_FILTER_OPTIONS." === 'bounty'");
    $page->assertScript(WALLET_FILTER.".getAttribute('aria-expanded')", 'true');

    pressOnFocused($page, 'ArrowDown');
    pressOnFocused($page, 'Enter');

    waitUntil($page, "document.querySelectorAll('#journal-body-{$character->character_id} > li').length === 1");
    waitUntil($page, WALLET_FILTER.".getAttribute('aria-expanded') === 'false'");
    $page->assertNoSmoke();
});

it('closes the wallet filter with Escape without selecting', function () {
    $character = actingAsCharacter();
    $page = visitWalletWithBounty($character);

    $page->typeSlowly('wallet-ref-type-filter', 'boun', 20);
    waitUntil($page, WALLET_FILTER_OPTIONS." === 'bounty'");

    pressOnFocused($page, 'ArrowDown');
    pressOnFocused($page, 'Escape');

    waitUntil($page, WALLET_FILTER_OPTIONS." === '' && ".WALLET_FILTER.".getAttribute('aria-expanded') === 'false'");
    // A selection would reload the journal within this time.
    $page->wait(1);
    $page->assertCount("#journal-body-{$character->character_id} > li", 15);
    $page->assertScript("window.location.search.includes('ref_type')", false);
});

it('keeps the selected entry types after a reload', function (string $device) {
    $character = actingAsCharacter();
    makeJournalEntries($character, 'player_donation', 'player_donation', 'bounty');

    $page = deviceVisit($device, '/character/wallets');
    waitForJournalRows($page, [$character->character_id => 3]);
    $page->type('wallet-ref-type-filter', 'bounty');
    $page->click('[role="option"]');
    waitForJournalRows($page, [$character->character_id => 1]);

    $page->refresh();
    waitForJournalRows($page, [$character->character_id => 1]);
    waitUntil($page, '!! '.buttonLabelled('Remove bounty'), 3000);

    $page->script(buttonLabelled('Remove bounty').'.click()');
    waitForJournalRows($page, [$character->character_id => 3]);
    $page->assertNoSmoke();
})->with(['desktop', 'iphone']);

it('expands a journal and a transaction row with the keyboard', function (string $list, string $detail) {
    $character = actingAsCharacter();
    makeJournalEntries($character, 'bounty');
    WalletTransaction::factory()->create([
        'wallet_transactionable_id' => $character->character_id,
        'wallet_transactionable_type' => CharacterInfo::class,
    ]);
    $row = "document.querySelector('#{$list}-body-{$character->character_id} > li')";
    $button = "{$row}?.querySelector('button')";

    $page = visit('/character/wallets');
    waitUntil($page, "!! {$button}", 4000);
    $page->assertScript(accessibleName($button), 'Expand');
    $page->assertScript("{$button}.getAttribute('aria-expanded')", 'false');

    tabToWithVisibleFocus($page, $button);
    pressOnFocused($page, 'Enter');
    waitUntil($page, "{$button}.getAttribute('aria-expanded') === 'true' && {$row}.innerText.includes('{$detail}')", 3000);

    pressOnFocused($page, 'Space');
    waitUntil($page, "{$button}.getAttribute('aria-expanded') === 'false' && ! {$row}.innerText.includes('{$detail}')", 3000);
    $page->assertNoSmoke();
})->with(['journal' => ['journal', 'Receiver'], 'transaction' => ['transaction', 'Unit Price']]);
