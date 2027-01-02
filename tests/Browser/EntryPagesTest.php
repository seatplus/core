<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;
use Seatplus\Eveapi\Models\SsoScopes;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

/** @return list<array{string, string}> the visible names and the paths of the step-up links */
function stepUpLinks(mixed $page): array
{
    return $page->script(<<<'JS'
        [...document.querySelectorAll('a[href*="/step_up"]')].map((link) => [
            [...link.querySelectorAll('*')].find((element) => element.children.length === 0 && element.textContent.trim())?.textContent.trim(),
            new URL(link.href).pathname,
        ])
        JS);
}

it('offers a way out of the error page', function (string $device) {
    actingAsCharacter();

    $page = deviceVisit($device, '/no-such-page');
    $page->waitForText('Page Not Found');

    expect($page->script("[...document.querySelectorAll('footer a')].map((link) => [link.textContent.trim(), link.href])"))->toBe([
        ['Contact Support', 'https://github.com/seatplus/core/issues/new'],
        ['Discord', 'https://discord.gg/sgvp7HMBPX'],
    ]);
    expect($page->script("document.querySelector('footer nav').lastElementChild.textContent.trim()"))->toBe('Discord')
        ->and($page->script('document.title'))->toBe('Page Not Found - Seatplus')
        ->and(firstLevelHeadings($page))->toBe(['Page Not Found']);

    // Inertia prevents the default of its own links, and the test must not leave the app.
    $page->script(<<<'JS'
        window.addEventListener('click', (event) => {
            window.isPlainLink = ! event.defaultPrevented;
            event.preventDefault();
        })
        JS);
    $page->click('Contact Support');
    $page->assertScript('window.isPlainLink');

    snap($page, "error-404-{$device}");
})->with(['desktop', 'iphone']);

it('shows the error page when a visit inside the app is forbidden', function (string $device) {
    actingAsSuperuser();

    $page = deviceVisit($device, '/character/assets');
    $page->waitForText('Character Assets');
    // Only an Inertia visit keeps the window, and Vue reports its errors to the console only.
    $page->script('(() => { window.isSameApp = true; window.loggedErrors = []; console.error = (error) => window.loggedErrors.push(String(error)); })()');

    if ($device === 'iphone') {
        $page->script("[...document.querySelectorAll('button')].find((button) => button.textContent.includes('Open sidebar')).click()");
    } else {
        $page->script("document.querySelectorAll('nav button[aria-expanded=false]').forEach((button) => button.click())");
    }
    waitUntil($page, "document.querySelector('a[href$=\"/configuration/settings\"]') !== null");

    auth()->user()->revokePermissionTo('superuser');
    cache()->flush();
    $page->script("document.querySelector('a[href$=\"/configuration/settings\"]').click()");

    $page->waitForText('Sorry, you are forbidden from accessing this page.');
    expect($page->script('document.title'))->toBe('Forbidden - Seatplus')
        ->and($page->script("document.querySelector('nav a[href$=\"/home\"]') === null"))->toBeTrue();
    $page->assertScript('window.isSameApp')->assertNoJavaScriptErrors();
    expect($page->script('window.loggedErrors'))->toBe([]);

    $page->script('history.back()');
    $page->waitForText('Character Assets');
    $page->assertScript('window.isSameApp')->assertNoJavaScriptErrors();
    expect($page->script('window.loggedErrors'))->toBe([]);
})->with(['desktop', 'iphone']);

it('lists the characters that can enable the ESI search', function (string $device) {
    $character = actingAsCharacter();
    $other = attachOwnedCharacter($character);
    updateRefreshTokenWithScopes($character->refreshToken, ['publicData']);
    updateRefreshTokenWithScopes($other->refreshToken, ['publicData']);
    cache()->flush();

    $page = deviceVisit($device, route('enable_esi_search', absolute: false));
    $page->waitForText('Update characters ESI scopes');
    $page->assertSee('You can freely choose which character');

    expect(stepUpLinks($page))->toEqualCanonicalizing([
        [$character->name, route('auth.eve.step_up', $character->character_id, false)],
        [$other->name, route('auth.eve.step_up', $other->character_id, false)],
    ])->and(firstLevelHeadings($page))->toBe(['Update characters ESI scopes']);

    snap($page, "enable-esi-search-{$device}");
    $page->assertNoSmoke();
})->with(['desktop', 'iphone']);

it('lists the characters without a required scope', function (string $device) {
    $character = actingAsCharacter();
    updateRefreshTokenWithScopes($character->refreshToken, ['publicData']);
    SsoScopes::query()->create([
        'morphable_id' => $character->corporation_id,
        'morphable_type' => CorporationInfo::class,
        'type' => 'default',
        'selected_scopes' => ['esi-assets.read_assets.v1'],
    ]);
    cache()->flush();
    // Only production enforces the scopes.
    app()->detectEnvironment(fn (): string => 'production');

    $page = deviceVisit($device, '/home');
    $page->waitForText('Update characters ESI scopes');

    expect(stepUpLinks($page))->toBe([[$character->name, route('auth.eve.step_up', $character->character_id, false)]])
        ->and(firstLevelHeadings($page))->toBe(['Update characters ESI scopes']);

    snap($page, "missing-required-scopes-{$device}");
    $page->assertNoSmoke();
})->with(['desktop', 'iphone']);

it('names the language select of the login page', function () {
    $page = visit('/login');
    $page->waitForText('Sign in');

    expect($page->script(accessibleName("document.querySelector('select')")))->toBe('Language')
        ->and(firstLevelHeadings($page))->toBe(['SeAT plus']);
});

it('loads the login page and its font only from Seatplus', function () {
    $page = visit('/login');
    $page->waitForText('Sign in');

    expect($page->script("document.fonts.load('16px \"Inter var\"').then(fonts => fonts.length)"))->toBe(1)
        ->and($page->script('performance.getEntriesByType("resource").map(entry => entry.name).filter(name => new URL(name).origin !== location.origin)'))->toBe([]);
});
