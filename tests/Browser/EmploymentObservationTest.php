<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Seatplus\Auth\Models\User;
use Seatplus\Eveapi\Models\Character\CharacterAffiliation;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;
use Seatplus\Eveapi\Models\Universe\Location;
use Seatplus\Eveapi\Models\Universe\Station;
use Seatplus\Web\Enums\EmploymentStatus;
use Seatplus\Web\Models\Employment\Employment;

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

/** A member of $corporationId whose first $missing of $total characters miss the required scope. */
function makeObservedMember(int $corporationId, string $name, int $total, int $missing): User
{
    $user = makeOnboardedUser($name);
    $main = $user->characters()->firstOrFail();
    $characters = [$main];
    while (count($characters) < $total) {
        $characters[] = attachOwnedCharacter($main);
    }

    foreach ($characters as $index => $character) {
        updateRefreshTokenWithScopes($character->refreshToken, $index < $missing ? ['publicData'] : ['esi-assets.read_assets.v1']);
    }
    CharacterAffiliation::query()
        ->whereIn('character_id', array_map(fn (CharacterInfo $character) => $character->character_id, $characters))
        ->update(['corporation_id' => $corporationId]);

    return $user;
}

it('observation — the list counts characters and is readable on every device', function (string $device) {
    $character = actingAsCharacter();
    makeObserverOfCorporation($character);
    seedObservableCorporation($character);
    $corporationName = 'Interstellar Logistics and Salvage Cooperative';
    CorporationInfo::query()->findOrFail($character->corporation_id)->update(['name' => $corporationName]);
    $member = makeObservedMember($character->corporation_id, 'Maximiliana Featherstonehaugh', total: 2, missing: 1);
    makeObservedMember($character->corporation_id, 'John Member', total: 2, missing: 2);
    Employment::query()->create([
        'subject_type' => User::class,
        'subject_id' => $member->getKey(),
        'corporation_id' => $character->corporation_id,
        'status' => EmploymentStatus::Active,
        'hired_at' => now(),
    ]);
    cache()->flush();
    $element = fn (string $text): string => "[...document.querySelectorAll('main *')].find((element) => element.children.length === 0 && element.textContent.includes(".json_encode($text).'))';

    $page = deviceVisit($device, '/employment');
    $page->waitForText('characters compliant');

    $badges = $page->script("[...document.querySelectorAll('main span')].filter((badge) => badge.children.length === 0).map((badge) => badge.textContent.trim())");
    expect($badges)->toContain('1 character missing scopes', '2 characters missing scopes', 'Active');

    $search = "document.querySelector('main input[type=text], main input[type=search]')";
    expect($page->script("({$search}.getAttribute('aria-label') ?? {$search}.labels[0]?.textContent ?? '').trim()"))->not->toBe('')
        ->and(cutTexts($page, "document.querySelector('main')", [$corporationName, 'Maximiliana Featherstonehaugh']))->toBe([]);

    if ($device === 'iphone') {
        $page->assertScript("{$search}.getBoundingClientRect().top >= {$element($corporationName)}.getBoundingClientRect().bottom");
        $name = $element('Maximiliana Featherstonehaugh');
        // The members have no fixed order, and the director misses a scope too.
        $page->assertScript("[...{$name}.closest('li').querySelectorAll('span')].find((badge) => badge.textContent.trim() === '1 character missing scopes').getBoundingClientRect().top >= {$name}.getBoundingClientRect().bottom");
        expect(sidewaysOverflow($page))->toBe([0, 0]);

        // The portrait and the link stay beside the name of a tall row.
        $row = "{$name}.closest('li')";
        $page->assertScript("[{$row}.querySelector('img'), {$row}.querySelector('[aria-label^=Inspect]')].every((element) => Math.abs(element.getBoundingClientRect().top - {$name}.getBoundingClientRect().top) < 8)");
    }

    $page->assertNoSmoke();
    snap($page, "observation-missing-scopes-{$device}");
})->with(['desktop', 'iphone']);

it('observation — the inspection starts with the assets, because a member has no log', function (string $device) {
    $character = actingAsCharacter();
    makeObserverOfCorporation($character);
    seedObservableCorporation($character);
    $user = makeObservedMember($character->corporation_id, 'Jane Member', total: 1, missing: 0);
    $memberCharacter = $user->characters()->firstOrFail();
    $location = Location::factory()->for(Station::factory(), 'locatable')->create();
    makeCharacterAsset($memberCharacter, $location->location_id, $location->location_id, ['name' => 'Member Ship']);
    cache()->flush();

    $page = deviceVisit($device, "/employment/{$character->corporation_id}/member/{$user->getKey()}");
    $page->waitForText('Inspect');

    expect($page->script("[...document.querySelectorAll('#tabs option')].map((tab) => tab.textContent.trim())"))
        ->toBe(['Assets', 'Contracts', 'Wallets', 'Contacts', 'Corporation History', 'Skills', 'Mails'])
        ->and($page->script("[...document.querySelectorAll('[data-tab]')].map((tab) => tab.dataset.tab)"))
        ->toBe(['Assets', 'Contracts', 'Wallets', 'Contacts', 'Corporation History', 'Skills', 'Mails'])
        ->and($page->script("document.getElementById('tabs').value"))->toBe('Assets')
        ->and($page->script("[...document.querySelectorAll('[data-tab][aria-current=true]')].map((tab) => tab.dataset.tab)"))->toBe(['Assets']);
    assetTextVisible($page, 'Member Ship');
    $page->assertNoSmoke();
})->with(['desktop', 'iphone']);
