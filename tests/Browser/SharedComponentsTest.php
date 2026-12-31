<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\EsiClient\EsiClient;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Contracts\ContractItem;
use Seatplus\Eveapi\Models\SsoScopes;
use Seatplus\Eveapi\Models\Universe\Group;
use Seatplus\Eveapi\Models\Universe\Location;
use Seatplus\Eveapi\Models\Universe\Station;
use Seatplus\Eveapi\Models\Universe\Type;
use Seatplus\Eveapi\Models\Wallet\WalletJournal;
use Seatplus\Eveapi\Services\Esi\AccessTokenProvider;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

const SHARED_WALLET_INPUT = "document.getElementById('wallet-ref-type-filter')";

const SHARED_OPTION_COUNT = "document.querySelectorAll('[role=option]').length";

const SHARED_DIALOG = "document.querySelector('[role=dialog]')";

/** Opens a wallet with one bounty and one donation. */
function visitSharedWallet(): mixed
{
    $character = actingAsCharacter();
    WalletJournal::factory()
        ->count(2)
        ->sequence(['ref_type' => 'bounty'], ['ref_type' => 'player_donation'])
        ->create([
            'wallet_journable_id' => $character->character_id,
            'wallet_journable_type' => CharacterInfo::class,
        ]);

    $page = visit('/character/wallets');
    waitUntil($page, "document.querySelectorAll('#journal-body-{$character->character_id} > li').length === 2");

    return $page;
}

function openSharedWalletList(mixed $page): void
{
    $page->click('#wallet-ref-type-filter');
    pressOnFocused($page, 'ArrowDown');
    waitUntil($page, SHARED_OPTION_COUNT.' > 0', 3000);
}

/** Lets the ESI search find two corporations and one solar system. */
function fakeSharedEsiSearch(CharacterInfo $character): void
{
    updateRefreshTokenWithScopes($character->refreshToken, ['esi-search.search_structures.v1']);
    cache()->flush();

    test()->mock(AccessTokenProvider::class)->shouldReceive('get')->andReturn('token');
    $esi = test()->mock(EsiClient::class);
    $esi->shouldReceive('withToken')->andReturnSelf();
    $esi->shouldReceive('invoke')->andReturnUsing(fn (string $method) => makeEsiRawResponse(makeEsiResult($method === 'get'
        ? (object) ['corporation' => [98000001, 98000002], 'solar_system' => [30000142]]
        : [
            (object) ['id' => 98000001, 'name' => 'Karma Fleet', 'category' => 'corporation'],
            (object) ['id' => 98000002, 'name' => 'Karma Wing', 'category' => 'corporation'],
            (object) ['id' => 30000142, 'name' => 'Karmaland', 'category' => 'solar_system'],
        ])));
}

/** Expects a labelled modal dialog that holds the focus while Tab goes round once in both directions. */
function assertSharedDialogHoldsFocus(mixed $page, string $title): void
{
    waitUntil($page, SHARED_DIALOG.'?.contains(document.activeElement)', 3000);
    $page->assertScript(SHARED_DIALOG.".getAttribute('aria-modal')", 'true');
    $page->assertScript('document.getElementById('.SHARED_DIALOG.".getAttribute('aria-labelledby')).innerText.trim()", $title);

    foreach (['Tab', 'Shift+Tab'] as $key) {
        for ($press = 0; $press < 8; $press++) {
            pressOnFocused($page, $key);
            waitUntil($page, SHARED_DIALOG.'.contains(document.activeElement)', 1000);
        }
    }
}

function assertSharedDialogReturnsFocus(mixed $page, string $opener): void
{
    waitUntil($page, SHARED_DIALOG.' === null', 3000);
    waitUntil($page, "document.activeElement === {$opener}", 3000);
}

it('removes a wallet filter with the first click while the list is open', function () {
    $page = visitSharedWallet();
    openSharedWalletList($page);
    pressOnFocused($page, 'Enter');
    $pill = "[...document.querySelectorAll('main button')].find((button) => button.textContent.trim().startsWith('Remove '))";
    waitUntil($page, "!! {$pill}");
    waitUntil($page, '! '.SHARED_WALLET_INPUT.'.disabled');

    openSharedWalletList($page);
    $page->script("{$pill}.dataset.test = 'wallet-pill'");
    $page->click('@wallet-pill');

    waitUntil($page, "! {$pill}", 3000);
    waitUntil($page, SHARED_OPTION_COUNT.' === 0', 3000);
    $page->assertNoSmoke();
});

it('closes the wallet list with Tab', function () {
    $page = visitSharedWallet();
    openSharedWalletList($page);

    pressOnFocused($page, 'Tab');

    waitUntil($page, SHARED_OPTION_COUNT.' === 0', 3000);
    $page->assertScript('document.activeElement !== '.SHARED_WALLET_INPUT);
});

it('leaves an open list without a selection', function (string $leaveWith) {
    $page = visitSharedWallet();
    openSharedWalletList($page);
    pressOnFocused($page, 'ArrowDown');

    $leaveWith === 'Tab' ? pressOnFocused($page, 'Tab') : $page->click('h1:has-text("Character Wallets")');

    waitUntil($page, SHARED_OPTION_COUNT.' === 0', 3000);
    // A selection would reload the journal within this time.
    $page->wait(1);
    $page->assertScript("location.search.includes('ref_type')", false);
})->with(['Tab', 'click']);

it('forgets a result of the ESI search when its name is deleted', function () {
    $character = actingAsCharacter();
    makeRecruiterOfCorporation($character, 'can open or close corporations for recruitment');
    fakeSharedEsiSearch($character);
    $selector = 'input[placeholder="Search any corporation"]';
    $submit = "[...document.querySelectorAll('main button')].findLast((button) => button.textContent.trim() === 'Open posting')";

    $page = visit('/recruitment/manage');
    $page->click('Open posting');
    $page->type($selector, 'Karma');
    waitUntil($page, SHARED_OPTION_COUNT.' === 3');
    pressOnFocused($page, 'Enter');
    waitUntil($page, "document.querySelector('{$selector}').value === 'Karma Fleet' && ! {$submit}.disabled", 3000);

    pressOnFocused($page, 'ControlOrMeta+a');
    pressOnFocused($page, 'Backspace');
    $page->assertScript("document.querySelector('{$selector}').value", '');
    waitUntil($page, "{$submit}.disabled", 3000);
});

it('refers to the wallet list only while it exists', function () {
    $page = visitSharedWallet();
    $page->assertScript(SHARED_WALLET_INPUT.".hasAttribute('aria-controls')", false);

    openSharedWalletList($page);
    $page->assertScript('document.getElementById('.SHARED_WALLET_INPUT.".getAttribute('aria-controls')).getAttribute('role')", 'listbox');

    $page->typeSlowly('wallet-ref-type-filter', 'xyz', 20);
    $page->waitForText('No matching entry types');
    $page->assertScript(SHARED_WALLET_INPUT.".hasAttribute('aria-controls')", false);
});

it('selects a result of the ESI search with the keyboard', function () {
    $character = actingAsCharacter();
    makeRecruiterOfCorporation($character, 'can open or close corporations for recruitment');
    fakeSharedEsiSearch($character);
    $selector = 'input[placeholder="Search any corporation"]';
    $input = "document.querySelector('{$selector}')";

    $page = visit('/recruitment/manage');
    $page->click('Open posting');
    $page->type($selector, 'Karma');
    waitUntil($page, SHARED_OPTION_COUNT.' === 3');
    $page->assertScript("{$input}.getAttribute('aria-expanded')", 'true');

    pressOnFocused($page, 'Escape');
    waitUntil($page, SHARED_OPTION_COUNT.' === 0', 3000);
    $page->assertScript("{$input}.value", 'Karma');

    pressOnFocused($page, 'ArrowDown');
    waitUntil($page, SHARED_OPTION_COUNT.' === 3', 3000);
    pressOnFocused($page, 'ArrowDown');
    pressOnFocused($page, 'ArrowDown');
    pressOnFocused($page, 'ArrowUp');
    pressOnFocused($page, 'Enter');

    waitUntil($page, "{$input}.value === 'Karma Wing'", 3000);
    waitUntil($page, SHARED_OPTION_COUNT.' === 0', 3000);
    $page->assertNoSmoke();
});

it('saves global scopes without a corporation that was chosen before', function () {
    $character = actingAsCharacter();
    userOfCharacter($character->character_id)->givePermissionTo(Permission::findOrCreate('superuser'));
    fakeSharedEsiSearch($character);
    $selector = 'input[placeholder="corporation or alliance name"]';

    $page = visit(route('view.create.scopes', absolute: false));
    $page->type($selector, 'Karma');
    waitUntil($page, SHARED_OPTION_COUNT.' > 0');
    pressOnFocused($page, 'ArrowDown');
    pressOnFocused($page, 'Enter');
    waitUntil($page, SHARED_OPTION_COUNT.' === 0', 3000);

    $page->script("[...document.querySelectorAll('[role=radio]')].find((option) => option.textContent.trim().startsWith('global')).click()");
    $page->script(scopeSwitch('Character Scopes', 'Skills').'.click()');
    $page->click('button:has-text("Save")');
    waitUntil($page, 'location.pathname === '.json_encode(route('settings.scopes', absolute: false)));

    expect(SsoScopes::query()->get(['morphable_id', 'type'])->toArray())->toBe([['morphable_id' => null, 'type' => 'global']]);
});

it('adds an item to the watchlist with the keyboard and the mouse', function (bool $usesKeyboard) {
    $character = actingAsCharacter();
    makeRecruiterOfCorporation($character, 'can open or close corporations for recruitment');
    openPostingWithStages($character->corporation_id, [['label' => 'Open', 'role' => null]]);
    foreach (['Tritanium Alpha', 'Tritanium Beta'] as $name) {
        Type::factory()->create(['group_id' => Group::factory()->state(['name' => 'Mineral']), 'name' => $name]);
    }
    cache()->flush();

    $page = visit('/recruitment/manage');
    $page->waitForText('Review stages');
    $page->script("[...document.querySelectorAll('button')].find((button) => button.textContent.includes('Manage watchlist')).click()");
    $page->type('input[placeholder="Search for items"]', 'Tritanium');
    waitUntil($page, SHARED_OPTION_COUNT.' === 2');
    $second = $page->script("document.querySelectorAll('[role=option]')[1].innerText.trim()");

    if ($usesKeyboard) {
        pressOnFocused($page, 'ArrowDown');
        pressOnFocused($page, 'Enter');
    } else {
        $page->click('[role="option"]:nth-child(2)');
    }

    waitUntil($page, "[...document.querySelectorAll('main button')].some((button) => button.textContent.trim() === ".json_encode("Remove {$second}").')', 3000);
    waitUntil($page, SHARED_OPTION_COUNT.' === 0', 3000);
    $page->assertNoSmoke();
})->with(['keyboard' => true, 'mouse' => false]);

it('keeps the focus in a modal and returns it', function (string $closeWith) {
    $character = actingAsCharacter();
    grantAclAdmin($character->character_id);
    $role = makeManualRole('Directors');
    $opener = "[...document.querySelectorAll('main button')].find((button) => button.textContent.trim() === 'Delete group')";

    $page = visit("/acl/hub/{$role->id}");
    waitUntil($page, "!! {$opener}");
    tabTo($page, $opener);
    pressOnFocused($page, 'Enter');
    assertSharedDialogHoldsFocus($page, 'Delete group');

    $closeWith === 'Escape' ? pressOnFocused($page, 'Escape') : $page->click('Cancel');

    assertSharedDialogReturnsFocus($page, $opener);
    expect($role->fresh())->not->toBeNull();
    $page->assertNoSmoke();
})->with(['Escape', 'Cancel']);

it('keeps the focus in a slide-over and returns it', function (string $closeWith) {
    actingAsCharacter();

    $page = visit('/character/wallets');
    $page->waitForText('Character Wallets');
    tabTo($page, buttonLabelled('Update'));
    pressOnFocused($page, 'Enter');
    assertSharedDialogHoldsFocus($page, 'Dispatch Update Job');

    $closeWith === 'Escape' ? pressOnFocused($page, 'Escape') : $page->click('[data-test=slide-over] button[aria-label="Close panel"]');

    assertSharedDialogReturnsFocus($page, buttonLabelled('Update'));
    $page->assertNoSmoke();
})->with(['Escape', 'button']);

it('keeps the scroll position of the page around a slide-over', function () {
    actingAsCharacter();
    $page = deviceVisit('iphone', '/character/wallets');
    $page->waitForText('Journal');
    $page->resize(393, 250);
    waitUntil($page, "document.querySelector('main').scrollHeight > document.querySelector('main').clientHeight + 300", 3000);
    $page->script("document.querySelector('main').scrollTop = 300");
    $page->script('((button) => { button.focus({ preventScroll: true }); button.click(); })('.buttonLabelled('Update').')');
    assertSharedDialogHoldsFocus($page, 'Dispatch Update Job');

    pressOnFocused($page, 'Escape');

    assertSharedDialogReturnsFocus($page, buttonLabelled('Update'));
    $page->assertScript("document.querySelector('main').scrollTop", 300);
});

it('dismisses a toast without closing the dialog below it', function () {
    userOfCharacter(actingAsCharacter()->character_id)->givePermissionTo(Permission::findOrCreate('superuser'));
    makeOnboardedUser('Jane Target');
    cache()->flush();
    $toast = "document.querySelector('[data-test=toast]')";

    $page = visit(route('server.settings', absolute: false));
    $page->click('li:has-text("Jane Target") button:has-text("Impersonate")');
    waitUntil($page, "!! {$toast}", 4000);
    $page->script("[...document.querySelectorAll('nav button')].find((button) => button.textContent.trim() === 'Character').click()");
    $page->click('nav a[href$="/character/wallets"]');
    $page->click('Update');
    waitUntil($page, '!! '.SHARED_DIALOG, 3000);
    $page->assertScript("!! {$toast}");

    $page->click('[data-test=toast] button');

    waitUntil($page, "! {$toast}", 3000);
    // Closing the dialog would take 300 ms.
    $page->wait(0.5);
    $page->assertScript('!! '.SHARED_DIALOG)->assertSee('Dispatch Update Job');
});

it('closes only an open list with the first Escape in a modal', function () {
    $character = actingAsCharacter();
    fakeSharedEsiSearch($character);
    $locationId = 987654321;
    Location::factory()->create(['location_id' => $locationId]);
    makeCharacterAsset($character, $locationId, $locationId);

    $page = visit('/character/assets');
    assetTextVisible($page, 'Add location information');
    $page->script("[...document.querySelectorAll('button')].find((button) => button.textContent.includes('Add location information')).click()");
    waitUntil($page, '!! '.SHARED_DIALOG, 3000);
    $page->type('input[placeholder="Search for a solar system"]', 'Karma');
    waitUntil($page, SHARED_OPTION_COUNT.' === 3');

    pressOnFocused($page, 'Escape');
    waitUntil($page, SHARED_OPTION_COUNT.' === 0', 3000);
    // Closing the modal would take 200 ms.
    $page->wait(0.5);
    $page->assertScript('!! '.SHARED_DIALOG);

    pressOnFocused($page, 'Escape');
    waitUntil($page, SHARED_DIALOG.' === null', 3000);
});

it('closes a modal with the first Escape while a search shows no list', function () {
    $character = actingAsCharacter();
    fakeSharedEsiSearch($character);
    $locationId = 987654321;
    Location::factory()->create(['location_id' => $locationId]);
    makeCharacterAsset($character, $locationId, $locationId);
    $input = "document.querySelector('input[placeholder=\"Search for a solar system\"]')";

    $page = visit('/character/assets');
    assetTextVisible($page, 'Add location information');
    $page->script("[...document.querySelectorAll('button')].find((button) => button.textContent.includes('Add location information')).click()");
    waitUntil($page, '!! '.SHARED_DIALOG, 3000);
    $page->type('input[placeholder="Search for a solar system"]', 'Ka');
    $page->assertScript("{$input}.getAttribute('aria-expanded')", 'false');

    pressOnFocused($page, 'Escape');
    waitUntil($page, SHARED_DIALOG.' === null', 3000);
});

it('moves the text cursor of a search with Home and End', function () {
    $page = visitSharedWallet();
    $page->typeSlowly('wallet-ref-type-filter', 'boun', 20);

    pressOnFocused($page, 'Home');
    $page->assertScript(SHARED_WALLET_INPUT.'.selectionStart', 0);

    pressOnFocused($page, 'End');
    $page->assertScript(SHARED_WALLET_INPUT.'.selectionStart', 4);
});

it('keeps the page still until a tap beside an open list has ended', function () {
    $character = actingAsCharacter();
    makeJournalEntries($character, 'bounty', 'player_donation');

    $page = deviceVisit('iphone', '/character/wallets?ref_type[]=bounty');
    waitForJournalRows($page, [$character->character_id => 1]);
    openSharedWalletList($page);

    // The browser looks for the target of the click after touchend, so nothing may move in between.
    $moved = $page->script(<<<'JS'
        new Promise((resolve) => {
            const pill = [...document.querySelectorAll('main button')].find((button) => button.textContent.trim().startsWith('Remove '));
            const { top } = pill.getBoundingClientRect();
            pill.dispatchEvent(new Event('touchend', { bubbles: true }));
            setTimeout(() => resolve(pill.getBoundingClientRect().top - top), 40);
        })
        JS);

    expect($moved)->toBe(0);
    waitUntil($page, SHARED_OPTION_COUNT.' === 0', 3000);
});

it('uses the width of a phone for a modal with a close button', function () {
    $character = actingAsCharacter();
    $contract = makeCharacterContracts($character, 1)->first();
    ContractItem::factory()->create([
        'contract_id' => $contract->contract_id,
        'type_id' => Type::factory()->state(['group_id' => Group::factory()]),
    ]);
    $link = "document.querySelector('#contracts-body-{$character->character_id} a[href*=\"/contract/\"]')";

    $page = deviceVisit('iphone', '/character/contracts');
    waitUntil($page, "!! {$link}");
    $page->script("{$link}.click()");
    $page->waitForText('Contract Details');

    // The container has a padding of 16 px on each side.
    waitUntil($page, "document.querySelector('[role=dialog] .shadow-xl')?.getBoundingClientRect().width === document.documentElement.clientWidth - 32", 3000);
});

it('returns the focus from a modal with a close button', function () {
    $character = actingAsCharacter();
    ContractItem::factory()->create([
        'contract_id' => makeCharacterContracts($character, 1)->first()->contract_id,
        'type_id' => Type::factory()->state(['group_id' => Group::factory()]),
    ]);
    $opener = "document.querySelector('#contracts-body-{$character->character_id} a[href*=\"/contract/\"]')";

    $page = visit('/character/contracts');
    waitUntil($page, "!! {$opener}");
    tabTo($page, $opener);
    pressOnFocused($page, 'Enter');
    assertSharedDialogHoldsFocus($page, 'Contract Details');

    $page->click('[role=dialog] button[aria-label="Close"]');

    assertSharedDialogReturnsFocus($page, $opener);
});

it('toggles a switch by its label', function () {
    $character = actingAsCharacter();
    $location = Location::factory()->for(Station::factory(), 'locatable')->create();
    $asset = makeCharacterAsset($character, $location->location_id, $location->location_id);
    $isOn = "document.getElementById('compact-view').getAttribute('aria-checked')";

    $page = visit('/character/assets');
    assetTextVisible($page, $asset->name);
    $page->assertScript($isOn, 'false');

    $page->click('label[for=compact-view]');
    waitUntil($page, "{$isOn} === 'true'", 3000);

    $page->click('label[for=compact-view]');
    waitUntil($page, "{$isOn} === 'false'", 3000);
});

/** @return list<string> the texts that describe the element, in the order they are read out */
function sharedDescriptions(mixed $page, string $element): array
{
    return $page->script("({$element}.getAttribute('aria-describedby') ?? '').split(' ').filter(Boolean).map((id) => document.getElementById(id)?.textContent.trim())");
}

it('connects a form field with its label, its help and its error', function () {
    $recruiter = actingAsCharacter();
    makeRecruiterOfCorporation($recruiter, 'can accept or deny applications');
    openPostingWithStages($recruiter->corporation_id, [['label' => 'Open', 'role' => null]]);
    $application = seedApplicantAtStage($recruiter->corporation_id, 'Jane Applicant');
    cache()->flush();
    $field = "document.getElementById('explanation')";
    $help = 'Write a few sentences about the decision, so that recruiters can learn from it in the future.';

    $page = visit("/recruitment/application/{$application->id}");
    $page->waitForText('Jane Applicant');
    $page->click('label:has-text("Reject application")');
    waitUntil($page, "!! {$field}", 3000);
    expect($page->script("[{$field}.required, {$field}.hasAttribute('aria-invalid')]"))->toBe([true, false])
        ->and(sharedDescriptions($page, $field))->toBe([$help]);

    $page->click('label:has-text("Explanation")');
    $page->assertScript("document.activeElement === {$field}");

    $page->click('Submit review');
    waitUntil($page, "{$field}.getAttribute('aria-invalid') === 'true'");
    expect(sharedDescriptions($page, $field))->toBe([$help, 'The explanation field is required when decision is rejected.']);
});

it('makes the fields on a phone large enough to prevent zooming', function () {
    $character = actingAsCharacter();
    makeRecruiterOfCorporation($character, 'can open or close corporations for recruitment');
    openPostingWithStages($character->corporation_id, [['label' => 'Screening', 'role' => null], ['label' => 'Final', 'role' => null]]);
    cache()->flush();

    $page = deviceVisit('iphone', '/recruitment/manage');
    $page->waitForText('Review stages');

    expect($page->script("[...document.querySelectorAll('main input, main select')].map((field) => parseFloat(getComputedStyle(field).fontSize))"))->toBe([16, 16, 16, 16])
        ->and($page->script("[...document.querySelectorAll('main button[aria-label^=\"Remove stage\"]')].every((button) => button.offsetWidth >= 24 && button.offsetHeight >= 24)"))->toBeTrue();
});

it('disables a form field while its value is saved', function () {
    actingAsCharacter();
    $select = "document.querySelector('main select')";

    $page = visit(route('user.settings', absolute: false));
    $page->waitForText('Main Character');
    holdRequests($page, 'locale');
    $page->script("{$select}.dataset.test = 'language'");
    $page->select('@language', 'de');
    waitUntil($page, 'window.heldRequests.size === 1');
    $page->assertScript("{$select}.disabled");

    releaseRequests($page);
    waitUntil($page, "! {$select}.disabled && {$select}.value === 'de'", 3000);
});

/** Opens the dialog for an unknown location, which searches its solar system through a fake ESI. */
function openSharedLocationModal(): mixed
{
    $character = actingAsCharacter();
    fakeSharedEsiSearch($character);
    $locationId = 987654321;
    Location::factory()->create(['location_id' => $locationId]);
    makeCharacterAsset($character, $locationId, $locationId);

    $page = visit('/character/assets');
    assetTextVisible($page, 'Add location information');
    $page->script(buttonLabelled('Add location information').'.click()');
    waitUntil($page, '!! '.SHARED_DIALOG, 3000);

    return $page;
}

it('chooses an option in a modal', function (bool $usesKeyboard) {
    $input = "document.querySelector('input[placeholder=\"Search for a solar system\"]')";

    $page = openSharedLocationModal();
    $page->type('input[placeholder="Search for a solar system"]', 'Karma');
    waitUntil($page, SHARED_OPTION_COUNT.' === 3');

    if ($usesKeyboard) {
        pressOnFocused($page, 'ArrowDown');
        pressOnFocused($page, 'Enter');
    } else {
        $page->click('[role=option]:has-text("Karma Wing")');
    }

    waitUntil($page, "{$input}.value === 'Karma Wing' && ".SHARED_OPTION_COUNT.' === 0', 3000);
    // Closing the modal would take 200 ms.
    $page->wait(0.5);
    $page->assertScript('!! '.SHARED_DIALOG);
    $page->assertNoSmoke();
})->with(['keyboard' => true, 'mouse' => false]);

it('keeps the focus in a modal when Tab leaves an open list', function (string $key) {
    $page = openSharedLocationModal();
    $page->type('input[placeholder="Search for a solar system"]', 'Karma');
    waitUntil($page, SHARED_OPTION_COUNT.' === 3');

    pressOnFocused($page, $key);
    waitUntil($page, SHARED_OPTION_COUNT.' === 0', 3000);

    for ($press = 0; $press < 8; $press++) {
        waitUntil($page, SHARED_DIALOG.'?.contains(document.activeElement)', 1000);
        pressOnFocused($page, $key);
    }
})->with(['Tab', 'Shift+Tab']);

it('chooses options in a slide-over and closes the list before the panel', function (bool $usesKeyboard) {
    $character = actingAsCharacter();
    foreach (range(1, 2) as $ignored) {
        $location = Location::factory()->for(Station::factory(), 'locatable')->create();
        makeCharacterAsset($character, $location->location_id, $location->location_id);
    }
    $pills = "[...document.querySelectorAll('[role=dialog] button')].filter((button) => (button.getAttribute('aria-label') ?? button.textContent).trim().startsWith('Remove ')).length";

    $page = deviceVisit('iphone', '/character/assets');
    waitUntil($page, "!! document.querySelector('#assets-body > *')");
    $page->click('button[data-test=asset-filters]');
    waitUntil($page, "document.querySelector('[data-test=slide-over]')?.getBoundingClientRect().right === window.innerWidth", 3000);

    $page->click('#region-filter + button');
    waitUntil($page, SHARED_OPTION_COUNT.' === 2', 3000);

    if ($usesKeyboard) {
        pressOnFocused($page, 'ArrowDown');
        pressOnFocused($page, 'Enter');
    } else {
        $page->click('[role=option]:nth-child(2)');
    }

    waitUntil($page, "{$pills} === 1", 3000);

    pressOnFocused($page, 'Escape');
    waitUntil($page, SHARED_OPTION_COUNT.' === 0', 3000);
    // Closing the panel would take 300 ms.
    $page->wait(0.5);
    $page->assertScript('!! '.SHARED_DIALOG);

    foreach (['Tab', 'Shift+Tab'] as $key) {
        for ($press = 0; $press < 9; $press++) {
            pressOnFocused($page, $key);
            waitUntil($page, SHARED_DIALOG.'.contains(document.activeElement)', 1000);
        }
    }

    pressOnFocused($page, 'Escape');
    waitUntil($page, SHARED_DIALOG.' === null', 3000);
    $page->assertNoSmoke();
})->with(['keyboard' => true, 'mouse' => false]);

it('aligns an empty line with the heading of its card and centres it elsewhere', function () {
    $character = actingAsCharacter();
    grantAclAdmin($character->character_id);
    $role = makeOnRequestRole('Logistics');
    $alignment = fn (string $text): string => "getComputedStyle([...document.querySelectorAll('main p')].find((line) => line.textContent.trim() === ".json_encode($text).')).textAlign';

    $page = visit("/acl/hub/{$role->id}?tab=members");
    $page->waitForText('No members yet.');
    foreach (['No pending applications.', 'No members yet.', 'No moderators yet.'] as $text) {
        $page->assertScript("['left', 'start'].includes({$alignment($text)})");
    }

    $page = visit('/acl/hub');
    $page->waitForText('You are not in any groups yet.');
    $page->assertScript($alignment('You are not in any groups yet.'), 'center');
});
