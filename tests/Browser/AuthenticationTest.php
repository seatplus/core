<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Seatplus\Auth\Models\CharacterUser;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Web\Models\Recruitment\Enlistment;

require_once __DIR__.'/helpers.php';

/*
 * Authentication browser tests — run against the real core app, never under the
 * modules' Testbench harness. visit()/assertNoSmoke()/screenshot() come from
 * pest-plugin-browser; user provisioning comes from tests/Browser/helpers.php.
 *
 * Ordered unauthenticated first, then authenticated.
 */

uses(RefreshDatabase::class);

/* ------------------------------------------------------------- unauthenticated */

it('renders the login page', function (string $device) {
    $page = deviceVisit($device, '/login');

    $page->assertNoSmoke();
    $page->assertSee('Sign in');
    snap($page, "login-{$device}");
})->with(['desktop', 'iphone']);

/* --------------------------------------------------------------- authenticated */

it('renders the dashboard for an authenticated user', function (string $device) {
    actingAsCharacter();

    $page = deviceVisit($device, '/home');

    $page->assertNoSmoke();
    $page->assertSee('Characters');

    // Let the lazy-loaded portraits (EveImage IntersectionObserver) settle so the
    // screenshot captures them rather than the placeholder SVGs.
    $page->wait(1);
    snap($page, "dashboard-{$device}");

    test()->assertAuthenticated();
})->with(['desktop', 'iphone']);

it('no longer shows the job postings section on the dashboard', function (string $device) {
    $character = actingAsCharacter();

    // An open posting for the character's corporation would previously have surfaced here as a
    // "Job Postings" card; open postings now live solely in the Job Portal.
    Enlistment::query()->create([
        'corporation_id' => $character->corporation->corporation_id,
        'type' => 'user',
    ]);

    $page = deviceVisit($device, '/home');

    $page->assertNoSmoke();
    $page->waitForText('Characters');
    $page->assertDontSee('Job Postings');

    snap($page, "dashboard-no-job-postings-{$device}");
})->with(['desktop', 'iphone']);

it('renders a dashboard card for every character the user owns', function (string $device) {
    $mainCharacter = actingAsCharacter();
    $secondCharacter = attachOwnedCharacter($mainCharacter);

    $page = deviceVisit($device, '/home');

    $page->assertNoSmoke();
    $page->waitForText('Characters');

    // Portraits lazy-load via EveImage's IntersectionObserver — let them attach.
    $page->wait(1);

    // The dashboard renders one card with a portrait per owned character, not just
    // the main. Assert both specific portraits resolve, and that exactly two character
    // portraits render — a main-only dashboard would show a single one.
    foreach ([$mainCharacter, $secondCharacter] as $character) {
        $page->assertAttributeContains(
            "[data-test='character-card'] img[src*='characters/{$character->character_id}/portrait']",
            'src',
            "images.evetech.net/characters/{$character->character_id}/portrait",
        );
    }

    $page->assertCount('[data-test="character-card"] img', 2);

    snap($page, "dashboard-multiple-characters-{$device}");
})->with(['desktop', 'iphone']);

it('replaces the placeholder of an added character once its data is loaded', function (string $device) {
    $main_character = actingAsCharacter();
    $character_id = 95725047;

    CharacterUser::create([
        'user_id' => userOfCharacter($main_character->character_id)->getKey(),
        'character_id' => $character_id,
        'character_owner_hash' => sha1((string) $character_id),
    ]);
    // The name lookup answers from this cache entry, because the test has no ESI.
    cache(["entityById:{$character_id}" => ['id' => $character_id, 'name' => 'Added Pilot']], now()->addHour());
    session()->flash('success', 'Character added/updated successfully');

    $page = deviceVisit($device, '/home');

    $page->waitForText('Added Pilot');
    $page->assertSee('Loading character data');
    $page->assertSee('Character added/updated successfully');
    $page->assertNoSmoke();
    snap($page, "dashboard-pending-character-{$device}");

    CharacterInfo::factory()->create(['character_id' => $character_id, 'name' => 'Loaded Pilot']);

    waitUntil($page, "document.body.innerText.includes('Loaded Pilot')");
    $page->assertDontSee('Loading character data');
    waitUntil($page, "document.body.innerText.split('Character added/updated successfully').length <= 2");
})->with(['desktop', 'iphone']);

it('wires the character portrait to the EVE image server', function (string $device) {
    $character = actingAsCharacter();

    $page = deviceVisit($device, '/home');

    // EveImage lazy-loads the portrait via an IntersectionObserver, mounting the
    // <img> a beat after the page settles — wait for it before asserting.
    $page->waitForText('Characters');
    $page->wait(1);

    // Scope to the dashboard character-card portrait so the locator
    // resolves to exactly one element — the character also appears as the sidebar
    // avatar, and a multi-match locator trips Playwright's strict mode.
    // assertAttributeContains waits for the (lazy) element to attach.
    //
    // We assert the *URL wiring* (correct CCP images.evetech.net portrait endpoint),
    // not that the bytes load — the factory character id has no real portrait on
    // Tranquility, so assertNoBrokenImages would be a false negative here.
    $selector = "[data-test='character-card'] img[src*='characters/{$character->character_id}/portrait']";

    $page->assertAttributeContains(
        $selector,
        'src',
        "images.evetech.net/characters/{$character->character_id}/portrait",
    );
})->with(['desktop', 'iphone']);

it('links to the EVE login to add characters', function (string $device) {
    actingAsCharacter();
    $link = "[...document.querySelectorAll('main a')].find((link) => link.textContent.trim() === 'Add characters')";

    $page = deviceVisit($device, '/home');
    $page->waitForText('Add characters');

    $page->assertScript("new URL(({$link}).href).pathname", route('auth.eve', absolute: false));
    tabToWithVisibleFocus($page, $link);
})->with(['desktop', 'iphone']);
