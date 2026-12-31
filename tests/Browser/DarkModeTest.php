<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

/** Stores the choice the way the switch does, because the user settings do not offer it yet. */
function storeTheme(mixed $page, string $theme, string $visibleText): void
{
    $page->script("localStorage.setItem('seatplus-theme', '{$theme}')");
    $page->refresh()->assertSee($visibleText);
}

const IS_DARK = "document.documentElement.classList.contains('dark')";

it('stays light until the user chooses a theme', function (string $device) {
    actingAsCharacter();

    deviceVisit($device, '/character/wallets')
        ->inDarkMode()
        ->assertSee('Character Wallets')
        ->assertScript(IS_DARK, false)
        ->assertNoSmoke();
})->with(['desktop', 'iphone']);

it('stores no theme until the user chooses one', function () {
    actingAsCharacter();

    visit('/character/wallets')
        ->assertSee('Character Wallets')
        ->assertScript("localStorage.getItem('seatplus-theme') === null", true);
});

it('does not offer the theme in the user settings yet', function () {
    actingAsCharacter();

    visit(route('user.settings', absolute: false))
        ->assertSee('Main Character')
        ->assertNotPresent('[data-test^="theme-"]')
        ->assertDontSee('Appearance');
});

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
