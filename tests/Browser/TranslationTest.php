<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Seatplus\Eveapi\Models\Universe\Location;
use Seatplus\Eveapi\Models\Universe\Station;
use Seatplus\Eveapi\Models\Wallet\WalletJournal;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

const JSON_TEXTS = 'history.state.page.props.jsonTranslations';

/** Runs a function of I18n.js, which a production build does not expose. */
function callI18n(mixed $page, string $function, array $translations, mixed ...$arguments): mixed
{
    $source = str_replace('export default class', 'return class', File::get(resource_path('js/i18n/I18n.js')));
    $arguments = json_encode([(object) $translations, ...$arguments], JSON_THROW_ON_ERROR);

    return $page->script('(new Function('.json_encode($source, JSON_THROW_ON_ERROR)."))().{$function}(...{$arguments})");
}

it('shows German texts and times right after the switch', function (string $device) {
    $character = actingAsCharacter();
    $character->update(['birthday' => now()->subYears(3)->subDay()]);

    $page = deviceVisit($device, route('user.settings', absolute: false));
    $page->assertSee('Language')->assertScript(JSON_TEXTS.'.Language === undefined')->assertScript('document.documentElement.lang', 'en');
    $page->select('select[aria-label="Language"]', 'de');

    $page->waitForText('Sprache');
    $page->assertScript(JSON_TEXTS.'.Language', 'Sprache')->assertScript('document.documentElement.lang', 'de');
    snap($page, "i18n-settings-de-{$device}");

    // A click keeps the app running, so the times have to follow without a page load.
    $page->script("window.isSameApp = true; document.querySelector('nav a[href$=\"/home\"]').click()");
    $page->waitForText('vor 3 Jahren');
    $page->assertScript('window.isSameApp')->assertScript(JSON_TEXTS.'.Language', 'Sprache');
    snap($page, "i18n-home-de-{$device}");

    $page->navigate(route('user.settings', absolute: false))->assertSee('Sprache');
    $page->select('select[aria-label="Sprache"]', 'en');
    $page->waitForText('Language');
    $page->assertDontSee('Sprache')->assertScript('document.documentElement.lang', 'en')->assertNoSmoke();
})->with(['desktop', 'iphone']);

it('switches the language of a guest', function () {
    $page = visit('/login');
    $page->select('select[aria-label="Language"]', 'de');

    $page->waitForText('Willkommen, bitte melde dich');
    $page->assertPresent('select[aria-label="Sprache"]')->assertScript('document.documentElement.lang', 'de')->assertNoSmoke();
});

it('keeps the texts on pages with partial reloads or without a layout', function (string $url, string $loaded) {
    $character = actingAsCharacter();
    makeJournalEntries($character, 'bounty_prizes');
    auth()->user()->update(['locale' => 'de']);

    $page = visit($url);
    $page->waitForText($loaded);
    $page->waitForEvent('networkidle');

    $page->assertScript(JSON_TEXTS.'.Language', 'Sprache')->assertNoSmoke();
})->with([
    'deferred lists' => ['/character/wallets', 'Kopfgelder'],
    'layout: null' => ['/character/mails', 'Mails'],
]);

it('formats numbers for the chosen language', function () {
    $character = actingAsCharacter();
    makeJournalEntries($character, 'bounty_prizes');
    WalletJournal::query()->update(['amount' => 1234567.5]);
    auth()->user()->update(['locale' => 'de']);

    $page = visit('/character/wallets');
    $page->waitForText('1.234.567,5');
    $page->assertNoSmoke();
});

it('formats the numbers of an asset for the chosen language', function (bool $isCompact) {
    $character = actingAsCharacter();
    $location = Location::factory()->for(Station::factory(), 'locatable')->create();
    $asset = makeCharacterAsset($character, $location->location_id, $location->location_id, ['name' => 'Mineral Stack', 'quantity' => 1_234_567]);
    $asset->type->update(['volume' => 0.01]);
    auth()->user()->update(['locale' => 'de']);

    $page = visit('/character/assets');
    assetTextVisible($page, 'Mineral Stack');
    if ($isCompact) {
        $page->script("document.getElementById('compact-view').click()");
        waitUntil($page, "document.getElementById('assets-body').innerText.includes('Quantity')", 3000);
    }

    assetTextVisible($page, '1.234.567');
    assetTextVisible($page, '12,3 km³');
    $page->assertNoSmoke();
})->with(['wide' => false, 'compact' => true]);

it('looks up a text like Laravel', function () {
    $page = visit('/login');
    $translations = [
        '*' => [
            'Saved. Reload: now' => 'Gespeichert. Neu laden: jetzt',
            'Name::suffix' => 'Name::Endung',
            'web::auth.title' => 'JSON zuerst',
            'Empty' => '',
        ],
        'web::' => ['auth' => ['title' => 'Gruppe', 'nested' => ['text' => 'Verschachtelt']]],
    ];

    $trans = fn (string $key, array $replace = []): mixed => callI18n($page, 'trans', $translations, $key, (object) $replace);

    expect($trans('Saved. Reload: now'))->toBe('Gespeichert. Neu laden: jetzt')
        ->and($trans('Name::suffix'))->toBe('Name::Endung')
        ->and($trans('web::auth.title'))->toBe('JSON zuerst')
        ->and($trans('web::auth.nested.text'))->toBe('Verschachtelt')
        ->and($trans('web::auth.nested.unknown'))->toBe('web::auth.nested.unknown')
        ->and($trans('Empty'))->toBe('Empty')
        ->and($trans('constructor'))->toBe('constructor')
        ->and($trans('Hello :name. Done: 5::6', ['name' => 'Ann']))->toBe('Hello Ann. Done: 5::6')
        ->and(callI18n($page, 'trans', ['*' => (object) []], 'Hi :name.', ['name' => 'Ann']))->toBe('Hi Ann.');
});

it('replaces placeholders like Laravel', function (string $text, array $replace) {
    $page = visit('/login');

    expect(callI18n($page, 'trans', [], $text, (object) $replace))->toBe(trans($text, $replace));
})->with([
    'prefix first' => [':name and :names', ['name' => 'Ann', 'names' => 'Ann, Bob']],
    'prefix last' => [':name and :names', ['names' => 'Ann, Bob', 'name' => 'Ann']],
    'repeated' => [':name, :name', ['name' => 'Ann']],
    'upper case' => [':NAME :Name :name', ['name' => 'ann']],
    'value like a placeholder' => [':a :b', ['a' => ':b', 'b' => 'x']],
    'value like a pattern' => [':price', ['price' => '$& $1']],
    'null' => ['a :name b', ['name' => null]],
    'number' => [':count', ['count' => 0]],
]);

it('chooses the plural like Laravel', function (string $text) {
    $dir = sys_get_temp_dir().'/i18n-'.uniqid();
    File::ensureDirectoryExists($dir);
    File::put("{$dir}/de.json", json_encode(['translated' => $text], JSON_THROW_ON_ERROR));
    Lang::addJsonPath($dir);
    $page = visit('/login');

    foreach ([0, 1, 2, 5, 1.5, -1] as $count) {
        expect(callI18n($page, 'trans_choice', [], $text, $count))->toBe(trans_choice($text, $count, [], 'en'), "en {$count}")
            ->and(callI18n($page, 'trans_choice', ['*' => ['translated' => $text]], 'translated', $count))
            ->toBe(trans_choice('translated', $count, [], 'de'), "de {$count}");
    }

    File::deleteDirectory($dir);
})->with([
    ':count item|:count items',
    'only one form for :count',
    '{0} none|{1} :count item|[2,*] :count items',
    '{0} none|:count item|:count items',
    '[*,0] none or less|[1,2] a few|many',
    '{1} one [sic] item|[2,*] several {odd} items',
    '[7,9] some|:count {x} item|:count [y] items',
]);

it('keeps a given count in the plural', function () {
    $page = visit('/login');

    expect(callI18n($page, 'trans_choice', [], ':count item|:count items', 1000, ['count' => '1,000']))->toBe('1,000 items');
});
