<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

/** Stores the choice the way the switch does, for pages without the switch. */
function storeTheme(mixed $page, string $theme, string $visibleText): void
{
    $page->script("localStorage.setItem('seatplus-theme', '{$theme}')");
    $page->refresh()->assertSee($visibleText);
}

const IS_DARK = "document.documentElement.classList.contains('dark')";

function chooseTheme(mixed $page, string $theme): void
{
    $page->click("[data-test=\"theme-{$theme}\"]");
}

it('follows the operating system until the user chooses a theme', function (string $device, bool $systemIsDark) {
    actingAsCharacter();

    $pending = deviceVisit($device, '/character/wallets');
    $page = $systemIsDark ? $pending->inDarkMode() : $pending;

    $page->assertSee('Character Wallets')
        ->assertScript(IS_DARK, $systemIsDark)
        ->assertNoSmoke();
})->with(['desktop', 'iphone'])->with(['dark system' => true, 'light system' => false]);

it('keeps a chosen theme on a system with the opposite one', function (string $theme, bool $systemIsDark) {
    actingAsCharacter();

    $pending = visit(route('user.settings', absolute: false));
    $page = $systemIsDark ? $pending->inDarkMode() : $pending;
    chooseTheme($page, $theme);

    $page->navigate('/character/wallets')
        ->assertSee('Character Wallets')
        ->assertScript(IS_DARK, ! $systemIsDark);
})->with(['light on a dark system' => ['light', true], 'dark on a light system' => ['dark', false]]);

it('is dark before the app starts', function () {
    actingAsCharacter();

    $page = visit('/character/wallets')->inDarkMode();
    $page->assertSee('Character Wallets');

    // Only the script in the head, without the app, decides about the first paint.
    $page->assertScript(<<<'JS'
        async () => {
            const page = new DOMParser().parseFromString(await (await fetch('/character/wallets')).text(), 'text/html');
            document.documentElement.classList.remove('dark');
            (0, eval)(page.querySelector('head script:not([src])').textContent);
            return document.documentElement.classList.contains('dark');
        }
        JS);
});

it('stores no theme until the user chooses one', function () {
    actingAsCharacter();

    visit('/character/wallets')
        ->assertSee('Character Wallets')
        ->assertScript("localStorage.getItem('seatplus-theme') === null", true);
});

it('offers the theme in the user settings', function (string $device) {
    actingAsCharacter();

    $page = deviceVisit($device, route('user.settings', absolute: false));
    $page->assertSee('Appearance')
        ->assertSee('Applies to this browser only.')
        ->assertScript("document.querySelector('[data-test=theme-auto]').getAttribute('aria-checked') === 'true'")
        ->assertScript("localStorage.getItem('seatplus-theme') === null");
    snap($page, "user-settings-theme-{$device}");

    chooseTheme($page, 'dark');
    $page->assertScript(IS_DARK, true)
        ->assertScript("localStorage.getItem('seatplus-theme') === 'dark'");

    chooseTheme($page, 'light');
    $page->assertScript(IS_DARK, false);

    chooseTheme($page, 'auto');
    $page->assertScript("document.querySelector('[data-test=theme-auto]').getAttribute('aria-checked') === 'true'")
        ->assertNoSmoke();
})->with(['desktop', 'iphone']);

it('chooses the theme with the keyboard', function () {
    actingAsCharacter();

    $page = visit(route('user.settings', absolute: false));
    $page->assertSee('Appearance');
    $page->keys('[data-test="theme-auto"]', 'ArrowLeft');

    $page->assertScript(IS_DARK, true)
        ->assertScript("document.activeElement.dataset.test === 'theme-dark'");
});

it('shows the progress bar in the accent colour of the theme', function (string $theme) {
    actingAsCharacter();

    $page = visit(route('user.settings', absolute: false));
    storeTheme($page, $theme, 'Main Character');

    $page->assertScript(<<<'JS'
        () => {
            const bar = document.body.appendChild(Object.assign(document.createElement('div'), { id: 'nprogress' }))
                .appendChild(Object.assign(document.createElement('div'), { className: 'bar' }));
            const accent = document.body.appendChild(document.createElement('div'));
            accent.style.background = 'var(--accent)';

            return getComputedStyle(bar).backgroundColor === getComputedStyle(accent).backgroundColor;
        }
        JS);
})->with(['light', 'dark']);

it('stays dark after a reload and on other pages', function (string $device) {
    actingAsCharacter();

    $page = deviceVisit($device, route('user.settings', absolute: false));
    storeTheme($page, 'dark', 'Main Character');
    $page->assertScript(IS_DARK, true);

    $page->navigate('/character/wallets')
        ->assertSee('Character Wallets')
        ->assertScript(IS_DARK, true);

    $page->navigate(route('user.settings', absolute: false));
    storeTheme($page, 'light', 'Main Character');
    $page->assertScript(IS_DARK, false)->assertNoSmoke();
})->with(['desktop', 'iphone']);

it('follows the operating system when the theme is auto', function (string $device, bool $systemIsDark) {
    actingAsCharacter();

    $pending = deviceVisit($device, route('user.settings', absolute: false));
    $page = $systemIsDark ? $pending->inDarkMode() : $pending;

    storeTheme($page, 'dark', 'Main Character');
    $page->assertScript(IS_DARK, true);

    storeTheme($page, 'auto', 'Main Character');
    $page->assertScript(IS_DARK, $systemIsDark);

    $page->navigate('/character/wallets')
        ->assertSee('Character Wallets')
        ->assertScript(IS_DARK, $systemIsDark);
})->with(['desktop', 'iphone'])->with(['dark system' => true, 'light system' => false]);

it('keeps the filter input readable in the dark', function () {
    actingAsCharacter();

    $page = visit('/character/wallets');
    storeTheme($page, 'dark', 'Character Wallets');

    $page->assertScript(IS_DARK, true);
    $page->assertScript("getComputedStyle(document.getElementById('wallet-ref-type-filter')).backgroundColor !== 'rgb(255, 255, 255)'", true);
});

it('keeps the asset search readable in the dark', function () {
    actingAsCharacter();

    $page = visit('/character/assets');
    storeTheme($page, 'dark', 'Character Assets');

    $page->assertScript(IS_DARK, true);
    $page->assertScript("getComputedStyle(document.getElementById('search')).backgroundColor !== 'rgb(255, 255, 255)'", true);
});
