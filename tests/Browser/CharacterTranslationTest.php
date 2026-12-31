<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Contracts\ContractItem;
use Seatplus\Eveapi\Models\Mail\Mail;
use Seatplus\Eveapi\Models\Mail\MailRecipients;
use Seatplus\Eveapi\Models\Universe\Group;
use Seatplus\Eveapi\Models\Universe\Location;
use Seatplus\Eveapi\Models\Universe\Station;
use Seatplus\Eveapi\Models\Universe\Type;
use Seatplus\Eveapi\Models\Wallet\WalletTransaction;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

function actingAsGermanCharacter(): CharacterInfo
{
    $character = actingAsCharacter();
    auth()->user()->update(['locale' => 'de']);

    return $character;
}

/**
 * The texts, labels and placeholders in the main area and in dialogs that still are one of $english.
 *
 * @param  list<string>  $english
 * @return list<string>
 */
function englishTexts(mixed $page, array $english): array
{
    $texts = json_encode($english, JSON_THROW_ON_ERROR);

    return $page->script(<<<JS
        ((english) => {
            const found = [...document.querySelectorAll('main, [role=dialog]')].flatMap((root) => [
                ...[...root.querySelectorAll('*')].flatMap((element) => [...element.childNodes]
                    .filter((node) => node.nodeType === Node.TEXT_NODE)
                    .map((node) => node.textContent.trim())),
                ...[...root.querySelectorAll('[aria-label], [placeholder]')]
                    .flatMap((element) => [element.getAttribute('aria-label'), element.getAttribute('placeholder')]),
            ]);

            return english.filter((text) => found.includes(text));
        })({$texts})
        JS);
}

const HEADER_BUTTONS = ['Select Character', 'Update'];

it('shows the assets in German', function (string $device) {
    $character = actingAsGermanCharacter();
    $location = Location::factory()->for(Station::factory(), 'locatable')->create();
    $container = makeCharacterAsset($character, $location->location_id, $location->location_id, ['name' => 'Kiste', 'is_singleton' => false]);
    makeCharacterAsset($character, $container->item_id, $location->location_id, ['name' => 'Inhalt der Kiste', 'location_flag' => 'Cargo']);
    Location::factory()->create(['location_id' => 987654321]);
    makeCharacterAsset($character, 987654321, 987654321);

    $page = deviceVisit($device, '/character/assets');
    assetTextVisible($page, 'Kiste');
    assetTextVisible($page, '1 Item');
    assetTextVisible($page, 'Unbekannte Struktur (987654321)');
    $page->assertSee('Charakter-Assets');
    if ($device === 'desktop') {
        assetTextVisible($page, '(verpackt)');
    } else {
        $page->click('[data-test=asset-filters]');
        $page->waitForText('Ergebnisse anzeigen');
        $lines = '((label) => { const range = document.createRange(); range.selectNodeContents(label); return new Set([...range.getClientRects()].map(({ top }) => top)).size; })';
        $page->assertScript($lines.'('.buttonLabelled('Ergebnisse anzeigen').')', 1);
        $page->assertScript($lines.'('.buttonLabelled('Alle zurücksetzen').')', 1);
    }
    waitUntil($page, "!! document.querySelector('input[placeholder=\"Alle Regionen\"]')", 3000);

    expect(englishTexts($page, [
        ...HEADER_BUTTONS, 'Character Assets', 'Filters', 'Clear all', 'Show results', 'Search', 'All regions',
        'Solar System', 'All systems', 'Compact view', 'Add location information', '(packaged)', '1 item',
    ]))->toBe([]);
    $page->wait(0.5);
    snap($page, "de-b-assets-{$device}");
    expect(sidewaysOverflow($page))->toBe([0, 0]);
    $page->assertNoSmoke();

    $page = deviceVisit($device, "/character/assets/{$character->character_id}/item/{$container->item_id}");
    $page->waitForText('Frachtraum');
    expect(englishTexts($page, ['Character Assets', 'Cargo']))->toBe([]);
    $page->assertNoSmoke();
})->with(['desktop', 'iphone']);

it('shows the wallets in German', function (string $device) {
    $character = actingAsGermanCharacter();
    makeJournalEntries($character, 'player_donation', 'market_escrow', 'bounty_prizes');
    WalletTransaction::factory()->create([
        'wallet_transactionable_id' => $character->character_id,
        'wallet_transactionable_type' => CharacterInfo::class,
    ]);

    $page = deviceVisit($device, '/character/wallets');
    waitForJournalRows($page, [$character->character_id => 3]);
    $page->assertSee('Charakter-Wallets')->assertSee('Spende eines Spielers');
    foreach (['journal' => 'Absender', 'transaction' => 'Stückpreis'] as $list => $detail) {
        waitUntil($page, "!! document.querySelector('#{$list}-body-{$character->character_id} > li button')", 4000);
        $page->script("document.querySelector('#{$list}-body-{$character->character_id} > li button').click()");
        $page->waitForText($detail);
    }

    expect(englishTexts($page, [
        ...HEADER_BUTTONS, 'Character Wallets', 'Balance', 'Transaction', 'Date', 'Type', 'Amount', 'Total',
        'Expand', 'Bought', 'Sold', 'Bought or Sold', 'Description', 'Sender', 'Receiver', 'Unit Price', 'Quantity',
        'Is personal', 'true', 'false', 'Location', 'Client', 'Filter journal entries', 'Search entry types…', 'Show entry types',
    ]))->toBe([]);
    snap($page, "de-b-wallets-{$device}");
    expect(sidewaysOverflow($page))->toBe([0, 0]);
    $page->assertNoSmoke();
})->with(['desktop', 'iphone']);

it('filters the journal by the translated and by the raw type', function (string $term) {
    $character = actingAsGermanCharacter();
    makeJournalEntries($character, 'player_donation', 'player_donation', 'bounty_prizes');
    $options = "[...document.querySelectorAll('[role=option]')].map((option) => option.innerText.trim()).join()";

    $page = visit('/character/wallets');
    waitForJournalRows($page, [$character->character_id => 3]);
    $page->click('#wallet-ref-type-filter');
    pressOnFocused($page, 'ArrowDown');
    waitUntil($page, "{$options} === 'Kopfgelder,Spende eines Spielers'", 3000);

    $page->type('wallet-ref-type-filter', $term);
    waitUntil($page, "{$options} === 'Kopfgelder'", 3000);
    $page->click('[role="option"]');

    waitForJournalRows($page, [$character->character_id => 1]);
    waitUntil($page, '!! '.buttonLabelled('Kopfgelder entfernen'), 3000);
    $page->assertScript("decodeURIComponent(window.location.search).includes('bounty_prizes')")->assertNoSmoke();
})->with(['kopfg', 'bounty_pri', 'bounty pri']);

it('names a journal type that has no translation', function () {
    $character = actingAsGermanCharacter();
    makeJournalEntries($character, 'brand_new_type');

    $page = visit('/character/wallets');
    $page->waitForText('brand new type');
    $page->assertDontSee('web::wallet_journal')->assertNoSmoke();
});

it('shows the contracts in German', function (string $device) {
    $character = actingAsGermanCharacter();
    $contract = makeCharacterContracts($character, 1, ['type' => 'courier', 'status' => 'in_progress', 'reward' => 5, 'collateral' => 7])->first();
    ContractItem::factory()->create([
        'contract_id' => $contract->contract_id,
        'type_id' => Type::factory()->state(['group_id' => Group::factory()]),
        'is_included' => true,
    ]);

    $page = deviceVisit($device, '/character/contracts');
    $page->waitForText('In Bearbeitung');
    $page->assertSee('Charakter-Contracts')->assertSee('Kurier');
    snap($page, "de-b-contracts-{$device}");
    expect(sidewaysOverflow($page))->toBe([0, 0]);
    $page->script("document.querySelector('#contracts-body-{$character->character_id} a[href*=\"/contract/\"]').click()");
    $page->waitForText('Enthaltene Items');

    expect(englishTexts($page, [
        ...HEADER_BUTTONS, 'Character Contracts', 'Contract Details', 'Issuer', 'Assignee', 'Accepted by', 'Issued by', 'Amounts',
        'Content', 'Courier', 'In progress', 'From', 'To', 'Price', 'Reward', 'Volume', 'Volume (m³)', 'Included Items', 'Quantity', 'Open contract',
    ]))->toBe([]);
    $page->assertNoSmoke();
})->with(['desktop', 'iphone']);

it('shows the contacts in German', function (string $device) {
    makeCharacterContact(actingAsGermanCharacter());

    $page = deviceVisit($device, '/character/contacts');
    $page->waitForText('Alle Kontakte');
    $page->assertSee('Charakter-Kontakte');

    expect(englishTexts($page, [
        ...HEADER_BUTTONS, 'Character Contacts', 'Contacts', 'Contact', 'Corporation standing', 'Alliance standing', 'Alliance',
        'All contacts', 'Only With Standing Offset', 'Filter contacts', 'Not set',
    ]))->toBe([]);
    snap($page, "de-b-contacts-{$device}");
    expect(sidewaysOverflow($page))->toBe([0, 0]);
    $page->assertNoSmoke();
})->with(['desktop', 'iphone']);

it('shows the skills in German', function (string $device) {
    seedCharacterSkills(actingAsGermanCharacter());

    $page = deviceVisit($device, '/character/skills');
    $page->waitForText('Skillpunkte');
    $page->assertSee('Charakter-Skills')->assertPresent('[role=img][aria-label^="Stufe "]');

    expect(englishTexts($page, [
        ...HEADER_BUTTONS, 'Character Skills', 'Skill Queue', 'Active level', 'Trained, not active', 'Unknown',
    ]))->toBe([]);
    snap($page, "de-b-skills-{$device}");
    expect(sidewaysOverflow($page))->toBe([0, 0]);
    $page->assertNoSmoke();
})->with(['desktop', 'iphone']);

it('shows the mails in German', function () {
    $character = actingAsGermanCharacter();
    $mail = Mail::factory()->create(['from' => $character->character_id, 'subject' => 'Flotte', 'body' => null]);
    MailRecipients::factory()->create([
        'mail_id' => $mail->id,
        'receivable_id' => $character->character_id,
        'receivable_type' => CharacterInfo::class,
    ]);

    $page = visit('/character/mails');
    $page->waitForText('Wähle eine Mail aus');
    $page->script("document.querySelector('#desktop-mail-list button').click()");
    $page->waitForText('Der Inhalt der Mail wurde noch nicht abgerufen.');

    expect(englishTexts($page, [...HEADER_BUTTONS, 'Character Mails', 'From', 'Received', 'Recipients']))->toBe([]);
    $page->assertNoSmoke();
});

it('shows the slide-overs of a character page in German', function () {
    actingAsGermanCharacter();

    $page = visit('/character/contacts');
    $page->click('Aktualisieren');
    $page->waitForText('Aktualisierung starten');
    $page->waitForText('Deine Charaktere');
    $page->waitForEvent('networkidle');
    expect(englishTexts($page, [
        'Dispatch Update Job', 'Your characters', 'Affiliated characters', 'job can be dispatched', 'no characters you own are eligible', 'Loading…',
    ]))->toBe([]);

    $page = visit('/character/contacts');
    $page->click('Charakter wählen');
    waitUntil($page, "!! document.querySelector('input[placeholder=\"Name des Charakters\"]')", 3000);
    expect(englishTexts($page, ['Select character', 'character name', 'Search by character name']))->toBe([]);
    $page->assertNoSmoke();
});

it('keeps the time of a comment up to date', function () {
    $recruiter = actingAsGermanCharacter();
    makeRecruiterOfCorporation($recruiter, 'can accept or deny applications');
    openPostingWithStages($recruiter->corporation_id, [['label' => 'Open', 'role' => null]]);
    $application = seedApplicantAtStage($recruiter->corporation_id, 'Jane Applicant');
    cache()->flush();

    $page = visit("/recruitment/application/{$application->id}");
    waitUntil($page, "document.getElementById('comment')?.getAttribute('aria-label') === 'Kommentar'");
    $page->type('#comment', 'Klingt gut');
    $page->click('Kommentieren');
    $page->waitForText('Kommentiert vor ein paar Sekunden');

    $page->script(<<<'JS'
        (() => {
            const RealDate = window.Date;
            window.Date = class extends RealDate {
                constructor(...values) {
                    super(...(values.length ? values : [RealDate.now() + 3 * 60 * 60 * 1000]));
                }
            };
        })()
        JS);
    $page->waitForText('Kommentiert vor 3 Stunden');
    $page->assertNoSmoke();
});

it('shows the inspection of an applicant in German', function (string $device) {
    $recruiter = actingAsGermanCharacter();
    makeRecruiterOfCorporation($recruiter, 'can accept or deny applications');
    openPostingWithStages($recruiter->corporation_id, [['label' => 'Open', 'role' => null]]);
    $application = seedApplicantAtStage($recruiter->corporation_id, 'Jane Applicant');
    cache()->flush();

    $page = deviceVisit($device, "/recruitment/application/{$application->id}");
    $page->waitForText('hat sich beworben');
    $page->assertSee('zuletzt aktualisiert');
    expect(englishTexts($page, [
        'Log', 'Contacts', 'Corporation History', 'Activity Log', 'Comment', 'Leave a comment', 'has applied', 'Never', 'Update',
    ]))->toBe([]);
    snap($page, "de-b-inspection-{$device}");

    openInspectionTab($page, $device, 'Corporation History');
    waitUntil($page, "[...document.querySelectorAll('main div')].some((element) => element.textContent.trim() === 'Corporation-Verlauf')", 3000);
    openInspectionTab($page, $device, 'Assets');
    waitUntil($page, "document.querySelector('main').innerText.includes('Alle Assets')", 3000);
    $page->assertNoSmoke();
})->with(['desktop', 'iphone']);
