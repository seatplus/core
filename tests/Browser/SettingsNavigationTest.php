<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Mockery\MockInterface;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Eveapi\Services\SeatplusVersion;

require_once __DIR__.'/helpers.php';

/*
 * Server-settings navigation browser test.
 *
 * The settings tab bar is static config (name/logo/route per tab) shared eagerly by
 * HandleInertiaRequests as `settingsNavigation` and read straight off the page props — there is
 * no post-mount axios/Ziggy fetch anymore. This proves the tabs render on first paint for a
 * superuser. The labels live in a desktop <nav> of <div>s AND a mobile <select> of <option>s, so
 * the nav is asserted via innerHTML (present on both viewports) rather than a visibility-sensitive
 * waitForText.
 */

uses(RefreshDatabase::class);

it('renders the server-settings navigation from a shared prop', function (string $device) {
    $character = actingAsCharacter();
    userOfCharacter($character->character_id)->givePermissionTo(Permission::findOrCreate('superuser'));
    cache()->flush();

    $page = deviceVisit($device, route('server.settings', absolute: false));
    // No assertNoSmoke here: the settings page's HorizonStats widget refreshes the `queueStats`
    // prop via an Inertia partial reload on mount, which resolves QueueStatsService (Horizon's
    // repositories) and can error under the test's Queue::fake. Unrelated to the navigation this
    // test covers.
    $page->waitForText('Available Settings');

    // Every configured tab rendered from the shared prop — no fetch required.
    $page->assertScript("document.body.innerHTML.includes('User List') && document.body.innerHTML.includes('SSO Setting') && document.body.innerHTML.includes('Schedules')");

    $page->assertScript("[...document.querySelectorAll('nav[aria-label=Settings] a')].map((link) => link.querySelectorAll('svg path').length > 0).join()", 'true,true,true,true');
    $page->assertSee('Seatplus '.SeatplusVersion::current());

    snap($page, "settings-navigation-{$device}");
})->with(['desktop', 'iphone']);

it('stacks the scope settings in one column on a phone', function () {
    $character = actingAsCharacter();
    userOfCharacter($character->character_id)->givePermissionTo(Permission::findOrCreate('superuser'));
    cache()->flush();

    $page = deviceVisit('iphone', route('view.create.scopes', absolute: false));
    $page->waitForText('Create Scope Settings');

    snap($page, 'scope-settings-columns-iphone');
    expect(gridColumnCount($page, "document.querySelector('[role=radiogroup]')"))->toBe(1);
});

it('confirms a cleared cache with a toast', function (string $device) {
    $character = actingAsCharacter();
    userOfCharacter($character->character_id)->givePermissionTo(Permission::findOrCreate('superuser'));
    cache()->flush();

    Artisan::shouldReceive('call')
        ->once()
        ->with('seatplus:cache:clear --force')
        ->andReturn(0);
    Route::get('/artisan-probe', fn () => Artisan::getFacadeRoot() instanceof MockInterface ? 'mocked' : 'real');

    $page = deviceVisit($device, route('server.settings', absolute: false));
    $page->waitForText('Clear Cache');

    // The real command wipes the shared Redis, so never click unless the server sees the mock.
    expect($page->script("fetch('/artisan-probe').then((response) => response.text())"))->toBe('mocked');

    // Vue only logs an error of a click handler, which assertNoJavaScriptErrors() does not see.
    $page->script('(() => { window.loggedErrors = []; console.error = (error) => window.loggedErrors.push(String(error)); })()');

    $page->click('Clear Cache');
    waitUntil($page, "document.querySelector('[data-test=toast], #inertia-error-dialog') !== null");

    $result = $page->script(<<<'JS'
        (() => ({
            errors: window.loggedErrors,
            hasDialog: document.querySelector('#inertia-error-dialog') !== null,
            hasToast: (document.querySelector('[data-test=toast]')?.innerText ?? '').includes('Cache cleared'),
        }))()
        JS);
    snap($page, "settings-cache-cleared-{$device}");

    expect($result)->toBe(['errors' => [], 'hasDialog' => false, 'hasToast' => true]);
    $page->assertNoJavaScriptErrors();
})->with(['desktop', 'iphone']);
