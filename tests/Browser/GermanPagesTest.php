<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Seatplus\Auth\Models\User;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;
use Seatplus\Eveapi\Models\Corporation\CorporationMemberTracking;
use Seatplus\Eveapi\Models\SsoScopes;
use Seatplus\Web\Enums\EmploymentStatus;
use Seatplus\Web\Models\Employment\Employment;
use Seatplus\Web\Models\Recruitment\Enlistment;
use Seatplus\Web\Services\Sidebar\Sidebar;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

/** Compares every text and name on the page with the English texts that have a different German one. */
function englishTextsOn(mixed $page): array
{
    $texts = File::json(base_path('modules/web/resources/lang/de.json'));
    $english = json_encode(array_keys(array_filter($texts, fn (string $german, string $text) => $german !== $text, ARRAY_FILTER_USE_BOTH)), JSON_THROW_ON_ERROR);

    return $page->script(<<<JS
        (() => {
            const escape = (text) => text.replace(/[.*+?^\${}()|[\\]\\\\]/g, '\\\\$&');
            const patterns = {$english}
                .flatMap((text) => text.split('|'))
                .map((text) => new RegExp('^' + escape(text).replace(/:[a-z]+/g, '.+') + '$'));
            const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
            const shown = [document.title.replace(' - Seatplus', '')];
            while (walker.nextNode()) {
                if (! walker.currentNode.parentElement.closest('script, style')) shown.push(walker.currentNode.textContent);
            }
            for (const element of document.querySelectorAll('body *')) {
                shown.push(...['aria-label', 'title', 'placeholder', 'alt'].map((name) => element.getAttribute(name) ?? ''));
            }

            return [...new Set(shown.map((text) => text.trim()).filter((text) => text && patterns.some((pattern) => pattern.test(text))))];
        })()
        JS);
}

function assertGerman(mixed $page, string $screenshot): void
{
    expect(englishTextsOn($page))->toBe([])
        ->and(sidewaysOverflow($page))->toBe([0, 0]);
    snap($page, $screenshot);
}

function speakGerman(): void
{
    auth()->user()->update(['locale' => 'de']);
}

it('shows the start page and the whole sidebar in German', function (string $device) {
    actingAsSuperuser();
    speakGerman();

    $page = deviceVisit($device, '/home');
    $page->waitForText('Charaktere hinzufügen');
    expect($page->script('document.title'))->toBe('Startseite - Seatplus');
    assertGerman($page, "de-c-home-{$device}");

    if ($device === 'iphone') {
        $page->script("[...document.querySelectorAll('button')].find((button) => button.textContent.includes('Seitenleiste öffnen')).click()");
        waitUntil($page, "document.querySelector('[role=dialog]')?.innerText.includes('Serverleistung')");
        $page->wait(0.4);
    } else {
        $page->script("document.querySelectorAll('nav button[aria-expanded=false]').forEach((button) => button.click())");
        $page->waitForText('Serverleistung');
    }
    $page->assertSee('Zugriffsgruppen')->assertSee('Mitgliederverfolgung')->assertSee('Stellenportal');
    assertGerman($page, "de-c-sidebar-{$device}");
    $page->assertNoSmoke();
})->with(['desktop', 'iphone']);

it('translates the sidebar right after the switch, the entries of a plugin included', function () {
    actingAsCharacter();
    $dir = sys_get_temp_dir().'/i18n-'.uniqid();
    File::ensureDirectoryExists($dir);
    File::put("{$dir}/de.json", '{"Industry": "Industrie", "Moon Mining": "Mondabbau"}');
    Lang::addJsonPath($dir);
    $sidebar = resolve(Sidebar::class);
    $sidebar->add(category: 'industry', name: 'Moon Mining', route: 'acl.create', icon: 'MoonIcon');
    $sidebar->add(category: 'industry', name: 'Not translated', route: 'enable_esi_search', icon: 'MoonIcon');

    $page = visit(route('user.settings', absolute: false));
    $page->waitForText('INDUSTRY');
    $page->script("[...document.querySelectorAll('nav button[aria-expanded=false]')].forEach((button) => button.click())");
    $page->waitForText('Moon Mining');
    $page->select('select[aria-label="Language"]', 'de');
    $page->waitForText('Mondabbau');

    $page->assertSee('Industrie')->assertSee('Startseite')->assertSee('Not translated');
    File::deleteDirectory($dir);
});

it('shows the entry pages in German', function (string $device) {
    $character = actingAsCharacter();
    speakGerman();
    updateRefreshTokenWithScopes($character->refreshToken, ['publicData']);
    cache()->flush();

    $page = deviceVisit($device, route('enable_esi_search', absolute: false));
    $page->waitForText('ESI-Scopes aktualisieren');
    assertGerman($page, "de-c-esi-search-{$device}");

    SsoScopes::query()->create([
        'morphable_id' => $character->corporation_id,
        'morphable_type' => CorporationInfo::class,
        'type' => 'default',
        'selected_scopes' => ['esi-assets.read_assets.v1'],
    ]);
    cache()->flush();
    // Only production enforces the scopes.
    app()->detectEnvironment(fn (): string => 'production');
    $page->navigate('/home')->waitForText('ESI-Scopes der Charaktere aktualisieren');
    assertGerman($page, "de-c-missing-scopes-{$device}");
})->with(['desktop', 'iphone']);

it('shows the login page and the error page in the language of the browser session', function (string $device) {
    $page = deviceVisit($device, '/login');
    $page->select('select[aria-label="Language"]', 'de');
    $page->waitForText('Anmelden');
    assertGerman($page, "de-c-login-{$device}");

    $page->navigate('/privacy')->waitForText('Betreiber dieser Instanz');
    assertGerman($page, "de-c-privacy-{$device}");

    $page->navigate('/legal-notices')->waitForText('Rechtliche Hinweise');
    assertGerman($page, "de-c-legal-notices-{$device}");

    $page->navigate('/no-such-page')->waitForText('Seite nicht gefunden');
    assertGerman($page, "de-c-error-{$device}");
})->with(['desktop', 'iphone']);

it('shows the onboarding in German', function (string $device) {
    config(['web.config.ONBOARDING' => true]);
    actingAsCharacter();
    speakGerman();
    foreach (['user', 'character'] as $type) {
        Enlistment::query()->create(['corporation_id' => CorporationInfo::factory()->create()->corporation_id, 'type' => $type]);
    }
    cache()->flush();

    $page = deviceVisit($device, '/onboarding');
    foreach ([1 => 'Willkommen, ', 2 => 'Ausschreibungen', 3 => 'Weiteren Charakter', 4 => 'Ausschreibungen'] as $step => $text) {
        $page->navigate("/onboarding?step={$step}")->waitForText($text);
        assertGerman($page, "de-c-onboarding-{$step}-{$device}");

        if (in_array($step, [2, 4], true)) {
            $page->script("document.querySelector('main button[aria-haspopup=dialog]').click()");
            $page->waitForText('Bei dieser Corporation bewirbst du dich');
            $page->wait(0.4);
            assertGerman($page, "de-c-apply-{$step}-{$device}");
        }
    }
})->with(['desktop', 'iphone']);

it('shows the observation and the member tracking in German', function (string $device) {
    $character = actingAsCharacter();
    speakGerman();
    $user = makeObserverOfCorporation($character);
    seedObservableCorporation($character);
    updateRefreshTokenWithScopes($character->refreshToken, ['publicData']);
    Employment::query()->create([
        'subject_type' => User::class,
        'subject_id' => $user->getKey(),
        'corporation_id' => $character->corporation_id,
        'status' => EmploymentStatus::Active,
        'hired_at' => now(),
    ]);
    CorporationMemberTracking::query()->update(['ship_type_id' => 999_999]);
    cache()->flush();

    $page = deviceVisit($device, '/employment');
    $page->waitForText('1 Charakter unvollständig');
    $page->assertSee('0/1 Charaktere vollständig')->assertSee('(vor 1 T.)')->assertSee('Aktiv');
    assertGerman($page, "de-c-observation-{$device}");

    $page->navigate('/corporation/tracking')->waitForText('Unbekanntes Schiff');
    $page->assertSee('1 Charakter fehlen Berechtigungen');
    $page->click('[data-test="scope-warning"] button');
    $page->waitForText('Details ausblenden');
    assertGerman($page, "de-c-tracking-{$device}");
    $page->assertNoSmoke();
})->with(['desktop', 'iphone']);

it('names the button to impersonate a user in German', function (string $device) {
    $recruiter = actingAsSuperuser();
    makeOnboardedUser('Jane Target');
    openPostingWithStages($recruiter->corporation_id, [['label' => 'Open', 'role' => null]]);
    $application = seedApplicantAtStage($recruiter->corporation_id, 'Jane Applicant');
    auth()->user()->update(['locale' => 'de']);
    cache()->flush();

    foreach (['users' => route('server.settings', absolute: false), 'application' => "/recruitment/application/{$application->id}"] as $view => $path) {
        $page = deviceVisit($device, $path);
        $page->waitForText('Anmelden als');
        $button = "[...document.querySelectorAll('main button, main a')].find((element) => element.innerText.trim() === 'Anmelden als')";
        $page->script("{$button}.scrollIntoView({ block: 'center' })");

        expect(cutTexts($page, $button, ['Anmelden als']))->toBe([])
            ->and($page->script("(({ left, right, height }) => left >= 0 && right <= window.innerWidth && height < 45)({$button}.getBoundingClientRect())"))->toBeTrue()
            ->and(sidewaysOverflow($page))->toBe([0, 0]);
        snap($page, "de-d-impersonate-{$view}-{$device}");
    }
})->with(['desktop', 'iphone']);

it('names the impersonated user in German', function (string $device) {
    actingAsSuperuser();
    makeOnboardedUser('Jane Target')->update(['locale' => 'de']);
    cache()->flush();

    $page = deviceVisit($device, route('server.settings', absolute: false));
    $page->click('li:has-text("Jane Target") button:has-text("Impersonate")');
    waitUntil($page, "document.querySelector('[data-test=impersonating-banner]') !== null");
    waitUntil($page, "document.querySelector('[data-test=toast]')?.textContent.includes('Angemeldet als Jane Target')");
    $page->navigate('/home')->waitForText($device === 'iphone' ? 'Angemeldet als Jane Target' : 'Du bist als Jane Target angemeldet und handelst in diesem Account.');
    assertGerman($page, "de-c-impersonation-{$device}");
})->with(['desktop', 'iphone']);

it('explains in German why an impersonated user gets no login with EVE', function (string $device) {
    config(['web.config.ONBOARDING' => true]);
    actingAsSuperuser();
    $target = makeOnboardedUser('Jane Target');
    $target->update(['locale' => 'de']);
    $character = $target->characters()->firstOrFail();
    attachOwnedCharacter($character);
    cache()->flush();
    $loginLinks = "document.querySelectorAll('a[href*=\"/auth/eve\"]').length";

    $page = deviceVisit($device, route('server.settings', absolute: false));
    $page->click('li:has-text("Jane Target") button:has-text("Impersonate")');
    waitUntil($page, "location.pathname === '/home' && document.querySelector('[data-test=impersonating-banner]') !== null");

    $page->navigate(route('character.assets', absolute: false))->waitForText('2 Charakteren fehlen Berechtigungen');
    $page->click('Details anzeigen');
    $page->waitForText('Details ausblenden');
    $page->assertScript("{$loginLinks} === 0");
    assertGerman($page, "de-e-scope-warning-{$device}");

    $page->navigate('/onboarding?step=3')->waitForText('Charaktere hinzufügen');
    $page->assertScript("{$loginLinks} === 0");
    assertGerman($page, "de-e-onboarding-{$device}");

    $page->navigate(route('enable_esi_search', absolute: false))->waitForText('Jane Target');
    $page->assertSee('Nur der Inhaber des Accounts kann die Scopes aktualisieren.');
    $page->assertScript("{$loginLinks} === 0");
    assertGerman($page, "de-e-enable-esi-search-{$device}");

    SsoScopes::query()->create([
        'morphable_id' => $character->corporation->corporation_id,
        'morphable_type' => CorporationInfo::class,
        'type' => 'default',
        'selected_scopes' => ['esi-skills.read_skills.v1'],
    ]);
    updateRefreshTokenWithScopes($character->refreshToken, ['publicData']);
    cache()->flush();
    // Only production enforces the scopes.
    app()->detectEnvironment(fn (): string => 'production');
    $page->navigate('/home')->waitForText('Diesen Charakteren fehlen ESI-Scopes.');
    $page->assertSee('Nur der Inhaber des Accounts kann die Scopes aktualisieren.');
    $page->assertScript("{$loginLinks} === 0");
    assertGerman($page, "de-e-missing-scopes-{$device}");
})->with(['desktop', 'iphone']);
