<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Seatplus\Auth\Models\User;
use Seatplus\Eveapi\Jobs\Seatplus\SdeImportJob;
use Seatplus\Eveapi\Jobs\Seatplus\UpdateCharacter;
use Seatplus\Eveapi\Models\Alliance\AllianceInfo;
use Seatplus\Eveapi\Models\Application;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;
use Seatplus\Eveapi\Models\Recruitment\ApplicationLogs;
use Seatplus\Eveapi\Models\Schedules;
use Seatplus\Eveapi\Models\SsoScopes;
use Seatplus\Eveapi\Services\Sde\SdeClient;
use Seatplus\Eveapi\Services\Sde\SdeImportState;
use Seatplus\Web\Models\ManualLocation;
use Seatplus\Web\Models\Recruitment\ApplicationRoundReview;
use Seatplus\Web\Models\Recruitment\Enlistment;
use Seatplus\Web\Support\AccessControl\AssignablePermissions;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

/**
 * Every visible text and accessible name of the page content, without the sidebar.
 *
 * @return list<string>
 */
function fixedTexts(mixed $page): array
{
    return $page->script(<<<'JS'
        (() => {
            const main = document.querySelector('main');
            const walker = document.createTreeWalker(main, NodeFilter.SHOW_TEXT);
            const texts = [document.title.replace(' - Seatplus', '')];
            while (walker.nextNode()) texts.push(walker.currentNode.textContent);
            for (const element of main.querySelectorAll('*')) {
                texts.push(...['aria-label', 'placeholder', 'title', 'alt'].map((name) => element.getAttribute(name) ?? ''));
            }

            return [...new Set(texts.map((text) => text.replace(/\s+/g, ' ').trim()).filter((text) => /[a-z]{2}/i.test(text)))];
        })()
        JS);
}

/** Shows every collapsed part of the page content. */
function openDisclosures(mixed $page): void
{
    $page->script("document.querySelectorAll('main button[aria-expanded=false][id^=headlessui-disclosure]').forEach((button) => button.click())");
    waitUntil($page, "! document.querySelector('main button[aria-expanded=false][id^=headlessui-disclosure]')", 3000);
}

function makeUserWithoutMain(): User
{
    return tap(new User)->save();
}

/** Imports static data while CCP offers $latestVersion, or is unreachable without one. */
function importStaticData(?string $latestVersion): void
{
    resolve(SdeImportState::class)->recordImport(staticDataRelease('1'));
    $request = test()->mock(SdeClient::class)->shouldReceive('latestRelease');
    $latestVersion === null
        ? $request->andThrow(new RuntimeException('unreachable'))
        : $request->andReturn(staticDataRelease($latestVersion));
}

/** Creates what the page $view shows and returns its path. */
function managementPath(string $view): string
{
    $character = actingAsSuperuser();
    $character->forceFill(['name' => 'Main Pilot'])->save();
    $user = userOfCharacter($character->character_id);
    CorporationInfo::query()->whereKey($character->corporation_id)->update(['name' => 'Karma Fleet', 'ticker' => 'KF']);
    AllianceInfo::query()->update(['name' => 'Goonswarm']);

    $group = makeControlGroup('Junior HR');
    openPostingWithStages($character->corporation_id, [['label' => 'Screening', 'role' => null], ['label' => 'Final', 'role' => $group]]);
    SsoScopes::query()->create([
        'morphable_id' => $character->corporation_id,
        'morphable_type' => CorporationInfo::class,
        'type' => 'default',
        'selected_scopes' => ['esi-assets.read_assets.v1', 'esi-universe.read_structures.v1'],
    ]);
    SsoScopes::query()->create(['type' => 'global', 'selected_scopes' => ['esi-skills.read_skills.v1']]);
    Schedules::query()->delete();
    $schedule = Schedules::query()->create(['job' => UpdateCharacter::class, 'expression' => '0 * * * *']);
    ManualLocation::factory()->create(['location_id' => 9001, 'name' => 'Keepstar', 'user_id' => $user->id]);

    return match ($view) {
        'manage' => '/recruitment/manage',
        'manage-empty' => tap('/recruitment/manage', fn () => Enlistment::query()->delete()),
        'portal' => '/recruitment',
        'portal-characters' => tap('/recruitment', fn () => Enlistment::query()->update(['type' => 'character'])),
        'portal-empty' => tap('/recruitment', fn () => Enlistment::query()->delete()),
        'portal-applied' => tap('/recruitment', function () use ($character, $user): void {
            $application = Application::query()->create([
                'corporation_id' => $character->corporation_id,
                'applicationable_type' => User::class,
                'applicationable_id' => $user->id,
            ]);
            ApplicationLogs::query()->create([
                'application_id' => $application->id,
                'causer_type' => User::class,
                'causer_id' => $user->id,
                'type' => 'decision',
                'comment' => '',
            ]);
            ApplicationRoundReview::query()->create([
                'application_id' => $application->id,
                'position' => 0,
                'causer_type' => User::class,
                'causer_id' => makeUserWithoutMain()->id,
                'decision' => 'accepted',
            ]);
        }),
        'reviews' => tap('/recruitment/reviews', function () use ($character): void {
            seedApplicantAtStage($character->corporation_id, 'Jane Applicant');
            seedApplicantAtStage($character->corporation_id, 'John Applicant')->update(['status' => 'rejected']);
        }),
        'reviews-empty' => '/recruitment/reviews',
        'application' => '/recruitment/application/'.seedApplicantAtStage($character->corporation_id, 'Jane Applicant')->id,
        'users' => route('server.settings', absolute: false),
        'schedules' => route('schedules.index', absolute: false),
        'static-data-new' => tap(route('schedules.index', absolute: false), function (): void {
            importStaticData('2');
            resolve(SdeImportState::class)->recordFailure('CCP is down');
        }),
        'static-data-importing' => tap(route('schedules.index', absolute: false), function (): void {
            importStaticData('1');
            Queue::fake();
            SdeImportJob::dispatch();
        }),
        'static-data-unreachable' => tap(route('schedules.index', absolute: false), fn () => importStaticData(null)),
        'schedules-create' => route('schedules.create', absolute: false),
        'schedules-details' => route('schedules.details', $schedule->id, false),
        'sso-overview' => route('settings.scopes', absolute: false),
        'sso-create' => route('view.create.scopes', absolute: false),
        'sso-edit' => route('view.scopes.settings', $character->corporation_id, false),
        'performance' => route('performance.index', absolute: false),
        'manual-locations' => route('manage.manual_locations', absolute: false),
        'user-settings' => route('user.settings', absolute: false),
        'groups' => tap('/acl/hub', function () use ($character, $user): void {
            addRoleMember(makeManualRole('Ops Team'), $user);
            makeOptInRoleForCorporation('Fleet Operations', $character->corporation_id);
        }),
        'group-wizard' => '/acl/create',
        'group-members' => tap(makeOnRequestRole('Logistics'), fn ($role) => makeApplicant($role, 'Jane Applicant'))->id |> (fn (int $id): string => "/acl/hub/{$id}?tab=members"),
        'group-configure' => '/acl/hub/'.makeManualRole('Ops Team')->id.'?tab=configure',
    };
}

/** Texts that are the same in both languages, and the data that the pages show. */
const SAME_IN_GERMAN = [
    '[KF] Karma Fleet', 'Karma Fleet', 'Karma Fleet | Goonswarm', 'Goonswarm', 'Main Pilot', 'Jane Applicant', 'John Applicant', 'Keepstar',
    'Junior HR', 'Ops Team', 'Fleet Operations', 'Logistics', '1. Screening', '2. Final',
    'Update Character', 'Update Corporation', 'Maintenance Job', 'Role Member Sync',
    'Assets', 'Contracts', 'Corporation', 'Deutsch', 'English', 'Job', 'Mails', 'Name', 'Scope', 'Skills', 'Status', 'System', 'Tabs', 'Wallet', 'Wallets',
];

/** Whether $text is a class name, the name of a permission or the installed version. */
function isTechnicalName(string $text): bool
{
    return str_starts_with($text, 'Seatplus\\') || str_starts_with($text, 'Seatplus dev-') || AssignablePermissions::all()->contains($text);
}

it('shows no English text in German', function (string $view, string $english, string $german) {
    $path = managementPath($view);

    $page = visit($path);
    $page->waitForText($english);
    $page->waitForEvent('networkidle');
    openDisclosures($page);
    $englishTexts = fixedTexts($page);

    auth()->user()->update(['locale' => 'de']);
    $page->navigate($path);
    $page->waitForText($german);
    $page->waitForEvent('networkidle');
    openDisclosures($page);

    $untranslated = array_diff(array_intersect(fixedTexts($page), $englishTexts), SAME_IN_GERMAN);
    expect(array_values(array_filter($untranslated, fn (string $text): bool => ! isTechnicalName($text))))->toBe([]);
    $page->assertNoSmoke();
})->with([
    'manage' => ['manage', 'Save posting', 'Ausschreibung schließen'],
    'manage, empty' => ['manage-empty', 'No postings yet', 'Noch keine Ausschreibungen'],
    'portal' => ['portal', 'Job Portal', 'Stellenportal'],
    'portal, characters' => ['portal-characters', 'Single character', 'Einzelner Charakter'],
    'portal, empty' => ['portal-empty', 'No open job postings', 'Keine offenen Ausschreibungen'],
    'portal, applied' => ['portal-applied', 'Screening passed by A recruiter', 'Screening: von einem Recruiter angenommen'],
    'reviews' => ['reviews', 'Stage 1 of 2: Screening', 'Stufe 1 von 2: Screening'],
    'reviews, empty' => ['reviews-empty', 'Nothing to review', 'Nichts zu prüfen'],
    'application' => ['application', 'Submit review', 'Prüfung abschließen'],
    'users' => ['users', 'User List', 'Nutzerliste'],
    'schedules' => ['schedules', 'Create schedule', 'Zeitplan erstellen'],
    'static data, never imported' => ['schedules', 'Not imported yet', 'Noch nicht importiert'],
    'static data, new version' => ['static-data-new', 'New static data available', 'Neue statische Daten verfügbar'],
    'static data, importing' => ['static-data-importing', 'Importing…', 'Wird importiert…'],
    'static data, unreachable' => ['static-data-unreachable', 'Could not check for a new version', 'Suche nach neuer Version fehlgeschlagen'],
    'schedules create' => ['schedules-create', 'Create Schedule', 'Zeitplan erstellen'],
    'schedules details' => ['schedules-details', 'Edit Schedule', 'Zeitplan bearbeiten'],
    'sso overview' => ['sso-overview', 'Create SSO setting', 'SSO-Einstellung erstellen'],
    'sso create' => ['sso-create', 'Create Scope Settings', 'Scope-Einstellungen erstellen'],
    'sso edit' => ['sso-edit', 'Edit Scope Settings', 'Scope-Einstellungen bearbeiten'],
    'performance' => ['performance', 'No finished updates yet.', 'Noch keine abgeschlossenen Aktualisierungen.'],
    'manual locations' => ['manual-locations', 'Submitted by', 'Eingereicht von'],
    'user settings' => ['user-settings', 'User Settings', 'Nutzereinstellungen'],
    'groups' => ['groups', 'My groups', 'Meine Gruppen'],
    'group wizard' => ['group-wizard', 'New group', 'Neue Gruppe'],
    'group members' => ['group-members', 'Pending applications', 'Ausstehende Anträge'],
    'group configure' => ['group-configure', 'Permissions', 'Berechtigungen'],
]);

it('fits the German texts on the page', function (string $device, string $view, string $german) {
    $path = managementPath($view);
    auth()->user()->update(['locale' => 'de']);

    $page = deviceVisit($device, $path);
    $page->waitForText($german);
    $page->waitForEvent('networkidle');
    openDisclosures($page);

    expect(sidewaysOverflow($page))->toBe([0, 0]);
    snap($page, "de-a-{$view}-{$device}");
})->with(['desktop', 'iphone'])->with([
    'manage' => ['manage', 'Ausschreibung schließen'],
    'portal' => ['portal-applied', 'Stellenportal'],
    'reviews' => ['reviews', 'Prüfungen'],
    'application' => ['application', 'Prüfung abschließen'],
    'users' => ['users', 'Servereinstellungen'],
    'static data' => ['static-data-new', 'Neue statische Daten verfügbar'],
    'schedules details' => ['schedules-details', 'Zeitplan bearbeiten'],
    'sso create' => ['sso-create', 'Scope-Einstellungen erstellen'],
    'manual locations' => ['manual-locations', 'Eingereicht von'],
    'user settings' => ['user-settings', 'Nutzereinstellungen'],
    'groups' => ['groups', 'Meine Gruppen'],
    'group wizard' => ['group-wizard', 'Neue Gruppe'],
    'group members' => ['group-members', 'Ausstehende Anträge'],
    'group configure' => ['group-configure', 'Berechtigungen'],
]);

it('shows the age of the static data in the language of the user', function (string $locale, string $import, string $failure) {
    $path = managementPath('static-data-new');
    auth()->user()->update(['locale' => $locale]);

    visit($path)->waitForText($import)->assertSee($failure);
})->with([
    'English' => ['en', 'ago, release of 28 Dec 2026', 'ago: CCP is down'],
    'German' => ['de', 'Version vom 28. Dez. 2026', 'fehlgeschlagen: CCP is down'],
]);

it('saves the requirement level that the translated list shows', function () {
    $path = managementPath('sso-edit');
    auth()->user()->update(['locale' => 'de']);

    $page = visit($path);
    $page->waitForText('Scope-Einstellungen bearbeiten');
    $page->click('[role=radio]:has-text("Nutzer")');
    $page->click('button:has-text("Speichern")');
    $page->waitForText('SSO-Einstellungen gespeichert');

    expect(SsoScopes::query()->whereNotNull('morphable_id')->sole()->type)->toBe('user');
});
