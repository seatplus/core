<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

function openSidebarOn(string $device, mixed $page): void
{
    if ($device === 'iphone') {
        $page->click('Open sidebar');
    }
}

function chooseTheme(mixed $page, string $theme): void
{
    $page->click("[data-test=\"theme-{$theme}\"]:visible");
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

    $page = deviceVisit($device, '/character/wallets');
    openSidebarOn($device, $page);
    chooseTheme($page, 'dark');
    $page->assertScript(IS_DARK, true);

    $page->navigate('/character/wallets')
        ->assertSee('Character Wallets')
        ->assertScript(IS_DARK, true);

    openSidebarOn($device, $page);
    chooseTheme($page, 'light');
    $page->assertScript(IS_DARK, false)->assertNoSmoke();
})->with(['desktop', 'iphone']);

it('follows the operating system when the user chooses system', function (string $device, bool $systemIsDark) {
    actingAsCharacter();

    $pending = deviceVisit($device, '/character/wallets');
    $page = $systemIsDark ? $pending->inDarkMode() : $pending;

    openSidebarOn($device, $page);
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

    $page = visit('/character/wallets');
    chooseTheme($page, 'dark');

    $page->assertScript("getComputedStyle(document.getElementById('wallet-ref-type-filter')).backgroundColor !== 'rgb(255, 255, 255)'", true);
});
