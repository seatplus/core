<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Seatplus\Eveapi\Models\Character\CharacterInfo;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

const SCOPE_WARNING = "document.querySelector('[data-test=\"scope-warning\"]')";

const WALLET_SCOPE = 'esi-wallet.read_character_wallet.v1';

/** A JS expression for the toggle of the warning as "name|aria-expanded". */
const SCOPE_WARNING_TOGGLE = <<<'JS'
    ((button) => `${(button?.getAttribute('aria-label') ?? button?.textContent ?? '').trim()}|${button?.getAttribute('aria-expanded')}`)(document.querySelector('[data-test="scope-warning"] button'))
    JS;

function withoutScopes(CharacterInfo $character): CharacterInfo
{
    updateRefreshTokenWithScopes($character->refreshToken, ['publicData']);

    return $character;
}

function withWalletScopes(CharacterInfo $character): CharacterInfo
{
    updateRefreshTokenWithScopes($character->refreshToken, config('eveapi.scopes.character.wallet'));

    return $character;
}

/** @return list<string> the paths of the visible "Fix" links */
function visibleFixLinks(mixed $page): array
{
    return $page->script(<<<'JS'
        [...document.querySelectorAll('[data-test="scope-warning"] a')]
            .filter((link) => link.textContent.trim() === 'Fix' && link.checkVisibility())
            .map((link) => new URL(link.href).pathname)
        JS);
}

function stepUpPath(CharacterInfo $character): string
{
    return route('auth.eve.step_up', $character->character_id, false);
}

function toggleScopeWarning(mixed $page, string $label, bool $isExpanded): void
{
    $page->click('[data-test="scope-warning"] button');
    waitUntil($page, SCOPE_WARNING_TOGGLE.' === '.json_encode($label.'|'.json_encode($isExpanded)));
}

it('offers the fix for a single character without expanding', function (string $device) {
    $complete = withWalletScopes(actingAsCharacter());
    $affected = withoutScopes(attachOwnedCharacter($complete));

    $page = deviceVisit($device, '/character/wallets');
    $page->assertSee('Character Wallets');
    waitUntil($page, SCOPE_WARNING.' !== null', 3000);

    $page->assertSeeIn('[data-test="scope-warning"]', '1 character is missing permissions');
    $page->assertScript(SCOPE_WARNING_TOGGLE, 'Show details|false');
    $page->assertScript(SCOPE_WARNING.'.innerText.includes('.json_encode(WALLET_SCOPE).')', false);
    expect(visibleFixLinks($page))->toBe([stepUpPath($affected)]);

    toggleScopeWarning($page, 'Hide details', true);
    $page->assertScript(SCOPE_WARNING.'.innerText.includes('.json_encode($affected->name).')');
    $page->assertScript(SCOPE_WARNING.'.innerText.includes('.json_encode(WALLET_SCOPE).')');
    $page->assertScript(SCOPE_WARNING.'.innerText.includes('.json_encode($complete->name).')', false);
    expect(array_unique(visibleFixLinks($page)))->toBe([stepUpPath($affected)]);

    toggleScopeWarning($page, 'Show details', false);
    waitUntil($page, '! '.SCOPE_WARNING.'.innerText.includes('.json_encode(WALLET_SCOPE).')');
    $page->assertNoSmoke();
})->with(['desktop', 'iphone']);

it('offers a fix per character once the details of several characters are shown', function (string $device) {
    $first = withoutScopes(actingAsCharacter());
    $second = withoutScopes(attachOwnedCharacter($first));

    $page = deviceVisit($device, '/character/wallets');
    $page->assertSee('Character Wallets');
    waitUntil($page, SCOPE_WARNING.' !== null', 3000);

    $page->assertSeeIn('[data-test="scope-warning"]', '2 characters are missing permissions');
    $page->assertScript(SCOPE_WARNING_TOGGLE, 'Show details|false');
    $page->assertScript(SCOPE_WARNING.'.innerText.includes('.json_encode($first->name).')', false);
    $page->assertScript(SCOPE_WARNING.'.innerText.includes('.json_encode($second->name).')', false);
    expect(visibleFixLinks($page))->toBe([]);

    toggleScopeWarning($page, 'Hide details', true);
    $page->assertScript(SCOPE_WARNING.'.innerText.includes('.json_encode($first->name).')');
    $page->assertScript(SCOPE_WARNING.'.innerText.includes('.json_encode($second->name).')');
    $page->assertScript(SCOPE_WARNING.'.innerText.includes('.json_encode(WALLET_SCOPE).')');
    expect(visibleFixLinks($page))->toEqualCanonicalizing([stepUpPath($first), stepUpPath($second)]);
})->with(['desktop', 'iphone']);

it('keeps the collapsed warning to one line on a desktop', function (int $affectedCount) {
    $character = withoutScopes(actingAsCharacter());
    if ($affectedCount === 2) {
        withoutScopes(attachOwnedCharacter($character));
    }

    $page = visit('/character/wallets');
    $page->assertSee('Character Wallets');
    waitUntil($page, SCOPE_WARNING.' !== null', 3000);

    expect($page->script(SCOPE_WARNING.'.getBoundingClientRect().height'))
        ->toBeGreaterThan(0)
        ->toBeLessThanOrEqual(80);
})->with([1, 2]);

it('toggles the warning with the keyboard', function () {
    withoutScopes(actingAsCharacter());

    $page = visit('/character/wallets');
    $page->assertSee('Character Wallets');
    waitUntil($page, SCOPE_WARNING.' !== null', 3000);

    tabToWithVisibleFocus($page, "document.querySelector('[data-test=\"scope-warning\"] button')");
    pressOnFocused($page, 'Enter');
    waitUntil($page, SCOPE_WARNING_TOGGLE." === 'Hide details|true'");
});

it('remembers on other pages whether the details are shown', function () {
    withoutScopes(actingAsCharacter());

    $page = visit('/character/wallets');
    $page->assertSee('Character Wallets');
    waitUntil($page, SCOPE_WARNING.' !== null', 3000);
    toggleScopeWarning($page, 'Hide details', true);

    // Only a visit through a link keeps the state, a full page load resets it.
    $page->click('nav a[href$="/character/contracts"]');
    waitUntil($page, "window.location.pathname === '/character/contracts' && document.title.includes('Contract')");
    waitUntil($page, SCOPE_WARNING_TOGGLE." === 'Hide details|true'");
    toggleScopeWarning($page, 'Show details', false);

    $page->click('nav a[href$="/character/wallets"]');
    waitUntil($page, "window.location.pathname === '/character/wallets' && document.title.includes('Wallet')");
    waitUntil($page, SCOPE_WARNING_TOGGLE." === 'Show details|false'");
});

it('shows no warning if no scope is missing', function () {
    withWalletScopes(actingAsCharacter());

    visit('/character/wallets')
        ->assertSee('Character Wallets')
        ->assertNotPresent('[data-test="scope-warning"]')
        ->assertDontSee('missing permissions')
        ->assertDontSee('Missing scopes warning')
        ->assertNoSmoke();
});
