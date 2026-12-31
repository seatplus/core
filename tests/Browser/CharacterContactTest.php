<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Seatplus\EsiClient\EsiClient;
use Seatplus\EsiClient\Exceptions\EsiTransportException;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Contacts\Contact;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;

require_once __DIR__.'/helpers.php';

/*
 * Character contacts browser tests — run against the real assembled core app.
 *
 * Covers the modernized contacts view: the per-character CharacterContactsComponent now receives
 * its rows via a keyed Inertia deferred prop (contacts, keyed by character_id) resolved on a
 * follow-up partial reload — no manual fetch. The card renders its rows once the deferred prop
 * arrives; before that the page shows a pulsing skeleton fallback. The contact row's EntityByIdBlock
 * resolves each contact_id asynchronously via the resolve.id + EveImage path (offline from the
 * DB — a factory CharacterInfo carries its own CharacterAffiliation, so its name renders without
 * ESI). A user always sees their OWN characters' contacts, so no permission is granted.
 * Provisioning comes from the suite helper actingAsCharacter() (core tests/Pest.php).
 */

uses(RefreshDatabase::class);

it('loads a character’s contacts via the fetch-swap POST (no 422)', function (string $device) {
    $character = actingAsCharacter();
    $contact = makeCharacterContact($character);

    $page = deviceVisit($device, '/character/contacts');
    $page->assertNoSmoke();
    $page->waitForText('Character Contacts');

    // The card header renders the owning character straight from the page prop (no async).
    $page->waitForText($character->name);

    // The rows arrive via the deferred `contacts` prop (partial reload after first paint). The
    // contact's resolved name appearing proves the load succeeded end-to-end
    // (Inertia::defer → ContactResource → deferred prop → EntityByIdBlock resolve).
    $page->waitForText($contact->name);
    $page->assertNoSmoke();

    snap($page, "character-contacts-{$device}");
})->with(['desktop', 'iphone']);

it('renders a contacts card for every character the user owns', function (string $device) {
    $mainCharacter = actingAsCharacter();
    $secondCharacter = attachOwnedCharacter($mainCharacter);

    // Each owned character needs at least one contact — the index() query only lists characters
    // that `has('contacts')`. The view then renders one CharacterContactsComponent per such owned
    // character, so both card headers must be present; a single-character scope would show only
    // the main's.
    makeCharacterContact($mainCharacter);
    makeCharacterContact($secondCharacter);

    $page = deviceVisit($device, '/character/contacts');
    $page->assertNoSmoke();
    $page->waitForText('Character Contacts');

    // Both owning characters' cards render (header EntityBlock is fed the whole character object,
    // so its name is present without async)…
    $page->waitForText($mainCharacter->name);
    $page->waitForText($secondCharacter->name);

    // …and each card renders its contact row once the deferred `contacts` prop lands. Assert the
    // rows are present (deterministic) rather than waiting on the contact's async name: the name
    // resolves via EntityByIdBlock's IntersectionObserver (threshold 1 — needs *full* visibility),
    // which a below-the-fold card on the short iPhone viewport may never satisfy, so a name wait is
    // flaky. End-to-end name resolution is already covered by the single-card test above. One row
    // per owned character's card → at least two.
    $page->assertScript("document.querySelectorAll('[data-test=\"contact-row\"]').length >= 2");

    // Best-effort: bring each card into view so its portraits/names resolve for the screenshot.
    foreach (['0', '1'] as $cardIndex) {
        $page->script("(document.querySelectorAll('[data-test=\"contact-row\"]')[{$cardIndex}] ?? document.body).scrollIntoView({ block: 'center' })");
        $page->waitForEvent('networkidle');
    }

    snap($page, "character-contacts-multiple-characters-{$device}");
})->with(['desktop', 'iphone']);

it('shows the id of a contact while ESI is unavailable', function (string $device) {
    $character = actingAsCharacter();
    Contact::factory()->create([
        'contactable_id' => $character->character_id,
        'contactable_type' => CharacterInfo::class,
        'contact_id' => 2_112_000_001,
        'contact_type' => 'character',
    ]);
    cache()->flush();

    $esi = Mockery::mock(EsiClient::class);
    $esi->shouldReceive('invoke')->andThrow(new EsiTransportException('timeout'));
    app()->instance(EsiClient::class, $esi);

    $page = deviceVisit($device, '/character/contacts');
    $page->waitForText('2112000001');
    $page->assertNoSmoke();

    snap($page, "character-contacts-esi-down-{$device}");
})->with(['desktop', 'iphone']);

it('marks the filter that is active and filters by standing offset', function (string $device) {
    $character = actingAsCharacter();
    $contact = makeCharacterContact($character);
    Contact::query()->update(['standing' => 7.25]);

    // The corporation of the contact has another standing with the own corporation.
    Contact::factory()->create([
        'contactable_id' => $character->corporation_id,
        'contactable_type' => CorporationInfo::class,
        'contact_id' => $contact->corporation_id,
        'contact_type' => 'corporation',
        'standing' => -2.5,
    ]);
    Contact::factory()->create([
        'contactable_id' => $character->character_id,
        'contactable_type' => CharacterInfo::class,
        'contact_id' => CharacterInfo::factory()->create()->character_id,
        'contact_type' => 'character',
        'standing' => 3.75,
    ]);

    $checked = "[...document.querySelectorAll('main input[type=radio]:checked')].map((radio) => radio.labels[0].textContent.trim()).join()";

    $page = deviceVisit($device, '/character/contacts');
    waitUntil($page, "document.body.innerText.includes('7.25') && document.body.innerText.includes('3.75')");

    $page->script("[...document.querySelectorAll('main label')].find((label) => label.textContent.trim() === 'Only With Standing Offset').click()");
    waitUntil($page, "! document.body.innerText.includes('3.75')", 3000);
    $page->assertSee('7.25')->assertSee('-2.5');
    $page->assertScript($checked, 'Only With Standing Offset');

    $page->refresh();
    waitUntil($page, "document.body.innerText.includes('7.25') && document.body.innerText.includes('3.75')");
    $page->assertScript($checked, 'All contacts');
    $page->assertNoSmoke();
})->with(['desktop', 'iphone']);
