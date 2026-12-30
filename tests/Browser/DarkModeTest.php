<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

function chooseTheme(mixed $page, string $theme): void
{
    $page->click("[data-test=\"theme-{$theme}\"]");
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

it('switches to dark and keeps the choice after a reload', function (string $device) {
    actingAsCharacter();

    $page = deviceVisit($device, route('user.settings', absolute: false));
    chooseTheme($page, 'dark');
    $page->assertScript(IS_DARK, true);

    $page->navigate('/character/wallets')
        ->assertSee('Character Wallets')
        ->assertScript(IS_DARK, true);

    $page->navigate(route('user.settings', absolute: false));
    chooseTheme($page, 'light');
    $page->assertScript(IS_DARK, false)->assertNoSmoke();
})->with(['desktop', 'iphone']);

it('follows the operating system when the user chooses system', function (string $device, bool $systemIsDark) {
    actingAsCharacter();

    $pending = deviceVisit($device, route('user.settings', absolute: false));
    $page = $systemIsDark ? $pending->inDarkMode() : $pending;

    chooseTheme($page, 'dark');
    $page->assertScript(IS_DARK, true);

    chooseTheme($page, 'auto');
    $page->assertScript(IS_DARK, $systemIsDark);

    $page->navigate('/character/wallets')
        ->assertSee('Character Wallets')
        ->assertScript(IS_DARK, $systemIsDark);
})->with(['desktop', 'iphone'])->with(['dark system' => true, 'light system' => false]);

it('keeps the filter input readable in the dark', function () {
    actingAsCharacter();

    $page = visit(route('user.settings', absolute: false));
    chooseTheme($page, 'dark');
    $page->navigate('/character/wallets')->assertSee('Character Wallets');

    $page->assertScript("getComputedStyle(document.getElementById('wallet-ref-type-filter')).backgroundColor !== 'rgb(255, 255, 255)'", true);
});
