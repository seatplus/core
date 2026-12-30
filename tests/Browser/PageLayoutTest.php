<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Wallet\Balance;
use Seatplus\Eveapi\Models\Wallet\WalletJournal;
use Seatplus\Eveapi\Models\Wallet\WalletTransaction;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

function actingAsSuperuserWithWallet(): CharacterInfo
{
    $character = actingAsCharacter();
    userOfCharacter($character->character_id)->givePermissionTo(Permission::findOrCreate('superuser'));
    WalletJournal::factory()->count(3)->create([
        'wallet_journable_id' => $character->character_id,
        'wallet_journable_type' => CharacterInfo::class,
    ]);
    WalletTransaction::factory()->count(3)->create([
        'wallet_transactionable_id' => $character->character_id,
        'wallet_transactionable_type' => CharacterInfo::class,
    ]);
    cache()->flush();

    return $character;
}

it('does not scroll sideways on a phone', function (string $routeName, string $text) {
    actingAsSuperuserWithWallet();

    $page = deviceVisit('iphone', route($routeName, absolute: false));
    $page->waitForText($text);
    $page->waitForEvent('networkidle');

    expect(sidewaysOverflow($page))->toBe([0, 0]);
})->with([
    'wallets' => ['character.wallets', 'Character Wallets'],
    'dashboard' => ['home', 'Home'],
    'server settings' => ['server.settings', 'Available Settings'],
]);

it('has the page title as its only first-level heading', function (string $device, string $routeName, string $title) {
    actingAsSuperuserWithWallet();

    $page = deviceVisit($device, route($routeName, absolute: false));
    $page->waitForText($title);

    expect($page->script("[...document.querySelectorAll('h1')].map((heading) => heading.textContent.trim())"))->toBe([$title]);
})->with(['desktop', 'iphone'])->with([
    'wallets' => ['character.wallets', 'Character Wallets'],
    'dashboard' => ['home', 'Home'],
    'mails' => ['character.mails', 'Character Mails'],
    'user settings' => ['user.settings', 'User Settings'],
]);

it('does not scroll sideways on a phone with long values', function (string $url, string $text) {
    $character = actingAsCharacter();
    $character->forceFill(['name' => 'Bartholomew Featherstonehaugh Wolfe I'])->save();
    $character->corporation->forceFill(['name' => 'The Honourable Corporation Of Interstellar Merchants'])->save();
    Balance::factory()->create([
        'balanceable_id' => $character->character_id,
        'balanceable_type' => CharacterInfo::class,
        'balance' => 123_456_789_012.34,
    ]);
    seedCharacterSkills($character);

    $page = deviceVisit('iphone', $url);
    $page->waitForText($text);
    $page->waitForEvent('networkidle');

    expect(sidewaysOverflow($page))->toBe([0, 0]);
})->with([
    'skills' => ['/character/skills', 'Small Hybrid Turret'],
    'dashboard' => ['/home', '123,456,789,012.34'],
]);

it('shows the label of a card beside a long corporation name', function (string $device, string $url, string $label) {
    $character = actingAsSuperuserWithWallet();
    $character->forceFill(['name' => 'Bartholomew Featherstonehaugh Wolfe I'])->save();
    $character->corporation->forceFill(['name' => str_repeat('The Honourable Corporation Of Interstellar Merchants ', 3)])->save();
    makeCharacterContracts($character, 1);
    cache()->flush();
    $labelElement = "[...document.querySelectorAll('main .overflow-hidden > :first-child div')].find((element) => element.children.length === 0 && element.textContent.trim() === '{$label}')";
    $card = "{$labelElement}.closest('.overflow-hidden')";

    $page = deviceVisit($device, $url);
    waitUntil($page, "!! {$labelElement} && ({$card}.scrollIntoView(), {$card}.querySelector('h3 + p')?.textContent.includes('Honourable'))");

    expect(cutTexts($page, $card, [$label]))->toBe([]);
    expect($page->script(<<<JS
        (() => {
            const label = {$labelElement}.getBoundingClientRect();
            const name = {$card}.querySelector('h3 + p').getBoundingClientRect();

            return label.top >= name.bottom || label.bottom <= name.top || label.left - name.right >= 8;
        })()
        JS))->toBeTrue();
})->with(['desktop', 'iphone'])->with([
    'contracts' => ['/character/contracts', 'Contracts'],
    'journal' => ['/character/wallets', 'Journal'],
    'transactions' => ['/character/wallets', 'Transaction'],
    'balance' => ['/character/wallets', 'Balance'],
]);

it('loads a name when the browser reports hidden and visible at once', function () {
    $character = actingAsSuperuserWithWallet();
    $name = json_encode($character->name);

    $page = visit('/home');
    $page->assertSee('Below you find all characters');

    // A busy browser delivers the changes of several frames in one call, the oldest first.
    $page->script(<<<'JS'
        (() => {
            const Observer = window.IntersectionObserver;
            window.IntersectionObserver = class extends Observer {
                constructor(callback, options) {
                    super((entries, observer) => callback([{ isIntersecting: false, target: entries[0].target }, ...entries], observer), options);
                }
            };
        })()
        JS);
    $page->click('nav button:has-text("Character")');
    $page->click('nav a[href$="/character/wallets"]');

    waitUntil($page, "location.pathname === '/character/wallets' && [...document.querySelectorAll('main h3')].some((heading) => heading.textContent.trim() === {$name})", 4000);
});
