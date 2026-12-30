<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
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

    // The layout clips the document, so a page that is too wide scrolls inside <main>.
    $overflow = $page->script(<<<'JS'
        [document.documentElement, document.querySelector('main')].map((element) => Math.max(0, element.scrollWidth - element.clientWidth))
        JS);
    expect($overflow)->toBe([0, 0]);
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
