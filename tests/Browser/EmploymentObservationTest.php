<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Seatplus\Eveapi\Models\Character\CharacterAffiliation;
use Seatplus\Eveapi\Models\Universe\Location;
use Seatplus\Eveapi\Models\Universe\Station;

require_once __DIR__.'/helpers.php';

/*
 * Browser tests for observation during employment (Personnel → Observation), run against the
 * assembled core app. A director observes their corporation's members (compliance + activity) and
 * inspects one across the shared tabs. Real logged-in character comes from core's actingAsCharacter().
 */

uses(RefreshDatabase::class);

// ═══ Observation ═══════════════════════════════════════════════════════════════════════════════

it('observation — a director sees a corporation\'s members with compliance and activity', function (string $device) {
    $character = actingAsCharacter();
    makeObserverOfCorporation($character);
    seedObservableCorporation($character);
    cache()->flush();

    $page = deviceVisit($device, '/employment');
    $page->assertNoSmoke();

    $page->waitForText('Observation');
    // Members are fetched asynchronously per corporation — wait for the member row to resolve.
    $page->waitForText('characters compliant');

    snap($page, "observation-{$device}");
})->with(['desktop', 'iphone']);

it('observation — a director inspects a member', function (string $device) {
    $character = actingAsCharacter();
    $user = makeObserverOfCorporation($character);
    seedObservableCorporation($character);
    cache()->flush();

    $page = deviceVisit($device, "/employment/{$character->corporation_id}/member/{$user->getKey()}");
    $page->assertNoSmoke();

    // The inspect header names the member; the shared inspection tabs render below it. (The Skills /
    // Contacts / Mails tab data is wired up on the multi-character branch, so only the default view is
    // asserted here.)
    $page->waitForText('Inspect');

    snap($page, "observation-inspect-{$device}");
})->with(['desktop', 'iphone']);

it('observation — the assets of a member are not those of the director', function (string $device) {
    $character = actingAsCharacter();
    makeObserverOfCorporation($character);
    seedObservableCorporation($character);
    $user = makeOnboardedUser('Jane Member');
    $memberCharacter = $user->characters()->firstOrFail();
    CharacterAffiliation::query()
        ->where('character_id', $memberCharacter->character_id)
        ->update(['corporation_id' => $character->corporation_id]);

    $location = Location::factory()->for(Station::factory(), 'locatable')->create();
    makeCharacterAsset($character, $location->location_id, $location->location_id, ['name' => 'Director Ship']);
    makeCharacterAsset($memberCharacter, $location->location_id, $location->location_id, ['name' => 'Member Ship']);
    cache()->flush();

    $page = deviceVisit($device, "/employment/{$character->corporation_id}/member/{$user->getKey()}");
    $page->waitForText('Inspect');
    if ($device === 'iphone') {
        $page->select('#tabs', 'Assets');
    } else {
        $page->click('[data-tab="Assets"]');
    }

    assetTextVisible($page, 'Member Ship');
    $page->assertDontSee('Director Ship');
    $page->assertNoSmoke();
    snap($page, "observation-inspect-assets-{$device}");
})->with(['desktop', 'iphone']);

it('observation — a director opens the containers and contracts of a member', function (string $device) {
    $character = actingAsCharacter();
    makeObserverOfCorporation($character);
    seedObservableCorporation($character);
    $user = makeOnboardedUser('Jane Member');
    $memberCharacter = $user->characters()->firstOrFail();
    CharacterAffiliation::query()
        ->where('character_id', $memberCharacter->character_id)
        ->update(['corporation_id' => $character->corporation_id]);
    makeInspectableDetails($memberCharacter, Location::factory()->for(Station::factory(), 'locatable')->create()->location_id);
    cache()->flush();

    assertInspectableDetailsOpen($device, "/employment/{$character->corporation_id}/member/{$user->getKey()}", 'observation-details');
})->with(['desktop', 'iphone']);

it('observation — the asset lists of a member switch with the keyboard', function (string $key) {
    $character = actingAsCharacter();
    makeObserverOfCorporation($character);
    seedObservableCorporation($character);
    $user = makeOnboardedUser('Jane Member');
    $memberCharacter = $user->characters()->firstOrFail();
    CharacterAffiliation::query()
        ->where('character_id', $memberCharacter->character_id)
        ->update(['corporation_id' => $character->corporation_id]);
    $location = Location::factory()->for(Station::factory(), 'locatable')->create();
    makeCharacterAsset($memberCharacter, $location->location_id, $location->location_id, ['name' => 'Member Ship']);
    cache()->flush();

    $page = visit("/employment/{$character->corporation_id}/member/{$user->getKey()}");
    $page->waitForText('Inspect');
    $page->click('[data-tab="Assets"]');
    assetTextVisible($page, 'Member Ship');

    tabToWithVisibleFocus($page, buttonLabelled('Assets in Unknown Locations'));
    pressOnFocused($page, $key);
    waitUntil($page, "! document.body.innerText.includes('Member Ship')");

    $page->keys('html > body', 'Shift+Tab');
    $page->assertScript('document.activeElement === '.buttonLabelled('All Assets'));
    pressOnFocused($page, $key);
    assetTextVisible($page, 'Member Ship');
    $page->assertNoSmoke();
})->with(['Enter', 'Space']);
