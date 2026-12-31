<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Seatplus\Auth\Models\User;
use Seatplus\EsiClient\EsiClient;
use Seatplus\Eveapi\Models\Application;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Character\CorporationHistory;
use Seatplus\Eveapi\Models\Recruitment\ApplicationLogs;
use Seatplus\Eveapi\Models\Universe\Location;
use Seatplus\Eveapi\Models\Universe\Station;
use Seatplus\Eveapi\Models\Wallet\WalletJournal;
use Seatplus\Eveapi\Services\Esi\AccessTokenProvider;
use Seatplus\Web\Models\Recruitment\Enlistment;

require_once __DIR__.'/helpers.php';

/*
 * End-to-end browser tests for the employee-recruitment lifecycle, run against the assembled core
 * app. They walk each persona through their surface and screenshot it:
 *   - HR manager  → Manage Recruitment (open posting, configure staged review)
 *   - Applicant   → Job Portal (apply, then see progress + reviewer-action timeline)
 *   - Junior/Senior reviewer → Reviews inbox (each sees ONLY the stage their control group handles)
 * Authorization model: a reviewer must be a recruiter for the corporation (director here) AND a
 * member of the stage's control group.
 */

uses(RefreshDatabase::class);

function commentAsRecruiter(Application $application): void
{
    ApplicationLogs::query()->create([
        'application_id' => $application->id,
        'causer_type' => User::class,
        'causer_id' => User::query()->value('id'),
        'type' => 'comment',
        'comment' => 'Internal remark',
    ]);
}

// ═══ HR manager — Manage Recruitment ══════════════════════════════════════════════════════════

it('manage — an HR manager finds a corporation through the ESI search', function () {
    $character = actingAsCharacter();
    makeRecruiterOfCorporation($character, 'can open or close corporations for recruitment');
    updateRefreshTokenWithScopes($character->refreshToken, ['esi-search.search_structures.v1']);
    cache()->flush();

    $this->mock(AccessTokenProvider::class)->shouldReceive('get')->andReturn('token');
    $esi = $this->mock(EsiClient::class);
    $esi->shouldReceive('withToken')->andReturnSelf();
    $esi->shouldReceive('invoke')->andReturnUsing(fn (string $method) => makeEsiRawResponse(makeEsiResult($method === 'get'
        ? (object) ['corporation' => [98000001]]
        : [(object) ['id' => 98000001, 'name' => 'Karma Fleet', 'category' => 'corporation']])));

    $page = visit('/recruitment/manage');
    $page->click('Open posting');
    $page->type('input[placeholder="Search any corporation"]', 'Karma');
    $page->waitForText('Karma Fleet');
    $page->click('Karma Fleet');
    $page->assertScript("document.querySelector('input[placeholder=\"Search any corporation\"]').value === 'Karma Fleet'");
});

it('manage — an HR manager sees their posting and its staged review process', function (string $device) {
    $character = actingAsCharacter();
    makeRecruiterOfCorporation($character, 'can open or close corporations for recruitment');

    $junior = makeControlGroup('Junior HR');
    $senior = makeControlGroup('Senior HR');
    openPostingWithStages($character->corporation_id, [
        ['label' => 'Screening', 'role' => $junior],
        ['label' => 'Final', 'role' => $senior],
    ]);
    cache()->flush();

    $page = deviceVisit($device, '/recruitment/manage');
    $page->assertNoSmoke();

    $page->waitForText('Manage Recruitment');
    // The stage labels live in editable inputs (values), not page text, so assert on their values.
    $page->waitForText('Review stages');
    $page->assertScript("Array.from(document.querySelectorAll('input')).some((i) => i.value === 'Screening')");
    $page->assertScript("Array.from(document.querySelectorAll('input')).some((i) => i.value === 'Final')");

    snap($page, "recruitment-manage-{$device}");
})->with(['desktop', 'iphone']);

it('manage — one click on "Open posting" opens the form and keeps it open', function (string $device) {
    $character = actingAsCharacter();
    makeRecruiterOfCorporation($character, 'can open or close corporations for recruitment');
    cache()->flush();

    $page = deviceVisit($device, '/recruitment/manage');
    $page->waitForText('Manage Recruitment');
    $isFormOpen = "document.querySelector('input[placeholder=\"Search any corporation\"]') !== null";
    expect($page->script($isFormOpen))->toBeFalse();

    $page->click('Open posting');
    waitUntil($page, $isFormOpen);

    // A click that arrives twice would close the form again.
    $page->wait(0.5);
    expect($page->script($isFormOpen))->toBeTrue();
    $page->assertNoSmoke();
})->with(['desktop', 'iphone']);

// ═══ Applicant — Job Portal ═══════════════════════════════════════════════════════════════════

it('portal — an applicant sees an open posting they can apply to', function (string $device) {
    $character = actingAsCharacter();

    openPostingWithStages($character->corporation_id, [['label' => 'Open', 'role' => null]]);
    cache()->flush();

    $page = deviceVisit($device, '/recruitment');
    $page->assertNoSmoke();

    $page->waitForText('Job Portal');
    $page->assertSee('Apply');

    snap($page, "recruitment-portal-{$device}");
})->with(['desktop', 'iphone']);

it('portal — an applicant sees their progress and reviewer-action timeline', function (string $device) {
    $character = actingAsCharacter();
    $user = userOfCharacter($character->character_id);

    $junior = makeControlGroup('Junior HR');
    openPostingWithStages($character->corporation_id, [
        ['label' => 'Screening', 'role' => $junior],
        ['label' => 'Final', 'role' => null],
    ]);

    // The acting user applies (account-wide) and has already passed screening.
    $application = Application::query()->create([
        'corporation_id' => $character->corporation_id,
        'applicationable_type' => User::class,
        'applicationable_id' => $user->getKey(),
    ]);
    ApplicationLogs::query()->create([
        'application_id' => $application->id,
        'causer_type' => User::class,
        'causer_id' => $user->getKey(),
        'type' => 'decision',
        'comment' => '',
    ]);
    cache()->flush();

    $page = deviceVisit($device, '/recruitment');
    $page->assertNoSmoke();

    // Progress is shown inline on the corporation's posting card (no separate panel).
    $page->waitForText('Job Portal');
    $page->assertSee('Under review');
    $page->assertSee('Stage 2 of 2');

    snap($page, "recruitment-my-application-{$device}");
})->with(['desktop', 'iphone']);

it('portal — an applicant cannot withdraw once a recruiter reacted', function (string $device) {
    $character = actingAsCharacter();
    $user = userOfCharacter($character->character_id);
    openPostingWithStages($character->corporation_id, [['label' => 'Screening', 'role' => null]]);
    $application = Application::query()->create([
        'corporation_id' => $character->corporation_id,
        'applicationable_type' => User::class,
        'applicationable_id' => $user->getKey(),
    ]);
    cache()->flush();

    $page = deviceVisit($device, '/recruitment');
    $page->assertNoSmoke();
    $page->waitForText('Withdraw application');

    // The comment arrives while the applicant still sees the button.
    commentAsRecruiter($application);
    $page->click('Withdraw application');

    $notice = 'A recruiter is already working on this application, so you can no longer withdraw it.';
    $page->waitForText($notice);
    $page->assertPresent('[data-test="toast"]');
    $page->assertDontSee('Withdraw application');
    $page->assertDontSee('Internal remark');

    // A fresh visit shows the explanation without the toast.
    $page = deviceVisit($device, '/recruitment');
    $page->waitForText($notice);
    $page->assertMissing('[data-test="toast"]');
    $page->assertDontSee('Withdraw application');
    $page->assertNoSmoke();

    snap($page, "recruitment-withdraw-locked-{$device}");
})->with(['desktop', 'iphone']);

it('onboarding — a refused removal shows the notice and keeps the application', function (string $device) {
    config(['web.config.ONBOARDING' => true]);
    $character = actingAsCharacter();
    Enlistment::query()->create(['corporation_id' => $character->corporation_id, 'type' => 'character']);
    $application = Application::query()->create([
        'corporation_id' => $character->corporation_id,
        'applicationable_type' => CharacterInfo::class,
        'applicationable_id' => $character->character_id,
    ]);
    commentAsRecruiter($application);
    cache()->flush();

    $page = deviceVisit($device, '/onboarding?step=4');
    $page->click('[data-test="open-application"]');
    $page->waitForText('Remove Application');
    $page->click('Remove Application');

    $page->waitForText('A recruiter is already working on this application');
    $page->assertSee('Remove Application');
    $page->assertNoSmoke();

    // The toast fades in.
    $page->wait(1);
    snap($page, "onboarding-withdraw-locked-{$device}");
})->with(['desktop', 'iphone']);

// ═══ Reviewers — Reviews inbox (the visibility filter) ════════════════════════════════════════

it('reviews — a junior reviewer sees an application waiting at their stage', function (string $device) {
    $character = actingAsCharacter();
    $reviewer = makeRecruiterOfCorporation($character, 'can accept or deny applications');

    $junior = makeControlGroup('Junior HR');
    $senior = makeControlGroup('Senior HR');
    addGroupMember($junior, $reviewer);
    openPostingWithStages($character->corporation_id, [
        ['label' => 'Screening', 'role' => $junior],
        ['label' => 'Final', 'role' => $senior],
    ]);
    seedApplicantAtStage($character->corporation_id, 'Jane Applicant', stage: 0);
    cache()->flush();

    $page = deviceVisit($device, '/recruitment/reviews');
    $page->assertNoSmoke();

    $page->waitForText('Reviews');
    $page->assertSee('Jane Applicant');
    $page->assertSee('Stage 1 of 2');

    snap($page, "recruitment-reviews-junior-{$device}");
})->with(['desktop', 'iphone']);

it('reviews — a junior reviewer does not see an application at a senior stage', function (string $device) {
    $character = actingAsCharacter();
    $reviewer = makeRecruiterOfCorporation($character, 'can accept or deny applications');

    $junior = makeControlGroup('Junior HR');
    $senior = makeControlGroup('Senior HR');
    addGroupMember($junior, $reviewer);
    openPostingWithStages($character->corporation_id, [
        ['label' => 'Screening', 'role' => $junior],
        ['label' => 'Final', 'role' => $senior],
    ]);
    // Already past screening — now at the senior-only stage.
    seedApplicantAtStage($character->corporation_id, 'Jane Applicant', stage: 1);
    cache()->flush();

    $page = deviceVisit($device, '/recruitment/reviews');
    $page->assertNoSmoke();

    $page->waitForText('Nothing to review');
    $page->assertDontSee('Jane Applicant');

    snap($page, "recruitment-reviews-junior-empty-{$device}");
})->with(['desktop', 'iphone']);

it('reviews — a senior reviewer sees the application at the final stage', function (string $device) {
    $character = actingAsCharacter();
    $reviewer = makeRecruiterOfCorporation($character, 'can accept or deny applications');

    $junior = makeControlGroup('Junior HR');
    $senior = makeControlGroup('Senior HR');
    addGroupMember($senior, $reviewer);
    openPostingWithStages($character->corporation_id, [
        ['label' => 'Screening', 'role' => $junior],
        ['label' => 'Final', 'role' => $senior],
    ]);
    seedApplicantAtStage($character->corporation_id, 'Jane Applicant', stage: 1);
    cache()->flush();

    $page = deviceVisit($device, '/recruitment/reviews');
    $page->assertNoSmoke();

    $page->waitForText('Reviews');
    $page->assertSee('Jane Applicant');
    $page->assertSee('Stage 2 of 2');

    snap($page, "recruitment-reviews-senior-{$device}");
})->with(['desktop', 'iphone']);

// ═══ Reviewer — application detail (the shared inspection tabs) ════════════════════════════════

it('reviews — a reviewer opens an application and sees the shared inspection tabs', function (string $device) {
    $character = actingAsCharacter();
    makeRecruiterOfCorporation($character, 'can accept or deny applications');

    openPostingWithStages($character->corporation_id, [['label' => 'Open', 'role' => null]]);
    $application = seedApplicantAtStage($character->corporation_id, 'Jane Applicant', stage: 0);
    cache()->flush();

    $page = deviceVisit($device, "/recruitment/application/{$application->id}");
    $page->assertNoSmoke();

    // The detail renders the applicant and the shared inspection tabs (their data is wired into
    // CharacterInspectionScrollProps on this branch). assertNoSmoke covers the render; the tab labels
    // live in a <select> on mobile, so they aren't reliably visible text to assert on across devices.
    $page->waitForText('Jane Applicant');

    snap($page, "recruitment-review-detail-{$device}");
})->with(['desktop', 'iphone']);

it('reviews — the application detail stacks in one column on a phone', function () {
    $character = actingAsCharacter();
    makeRecruiterOfCorporation($character, 'can accept or deny applications');

    openPostingWithStages($character->corporation_id, [['label' => 'Open', 'role' => null]]);
    $application = seedApplicantAtStage($character->corporation_id, 'Jane Applicant', stage: 0);
    cache()->flush();

    $page = deviceVisit('iphone', "/recruitment/application/{$application->id}");
    $page->waitForText('Jane Applicant');

    snap($page, 'recruitment-review-columns-iphone');
    expect(gridColumnCount($page, "document.getElementById('tabs')"))->toBe(1);
});

it('reviews — the inspection tabs render the applicant\'s data', function (string $device) {
    $character = actingAsCharacter();
    makeRecruiterOfCorporation($character, 'can accept or deny applications');

    openPostingWithStages($character->corporation_id, [['label' => 'Open', 'role' => null]]);
    $application = seedApplicantAtStage($character->corporation_id, 'Jane Applicant', stage: 0);

    // Give the applicant's character skills and a wallet journal so the review tabs show real data.
    $applicant = User::query()->findOrFail($application->applicationable_id);
    $applicantCharacter = CharacterInfo::query()->findOrFail($applicant->main_character_id);
    seedCharacterSkills($applicantCharacter);
    WalletJournal::factory()
        ->count(5)
        ->sequence(fn ($sequence) => ['date' => now()->subHours($sequence->index * 6)])
        ->create([
            'wallet_journable_id' => $applicantCharacter->character_id,
            'wallet_journable_type' => CharacterInfo::class,
        ]);
    CorporationHistory::factory()
        ->count(3)
        ->create([
            'character_id' => $applicantCharacter->character_id,
            // The applicant's own corporation resolves from the database, without a live ESI call.
            'corporation_id' => $applicantCharacter->corporation->corporation_id,
        ]);
    makeCharacterContracts($applicantCharacter, 3);
    // Both hold an item at the same place, so the recruiter's own item must not show up.
    $known = Location::factory()->for(Station::factory(), 'locatable')->create();
    $unknown = Location::factory()->create();
    makeCharacterAsset($character, $known->location_id, $known->location_id, ['name' => 'Recruiter Ship']);
    makeCharacterAsset($applicantCharacter, $known->location_id, $known->location_id, ['name' => 'Applicant Ship']);
    makeCharacterAsset($applicantCharacter, $unknown->location_id, $unknown->location_id, ['name' => 'Hidden Ship']);
    cache()->flush();

    $page = deviceVisit($device, "/recruitment/application/{$application->id}");
    $page->assertNoSmoke();
    $page->waitForText('Jane Applicant');

    // The tab switcher is a clickable div bar on desktop and a <select id="tabs"> on mobile — switch
    // the active tab the way the current viewport exposes it (the desktop divs are display:none on
    // mobile, so a data-tab click there would never land).
    $switchTab = function (string $tab) use ($page, $device) {
        if ($device === 'iphone') {
            $page->script("const s = document.getElementById('tabs'); s.value = ".json_encode($tab).'; s.dispatchEvent(new Event("change", { bubbles: true }));');

            return;
        }

        $page->click('[data-tab="'.$tab.'"]');
    };

    // Skills tab — the applicant's trained skills.
    $switchTab('Skills');
    $page->waitForText('Gunnery');
    snap($page, "recruitment-review-tab-skills-{$device}");

    // Wallets tab — the applicant's wallet journal.
    $switchTab('Wallets');
    $page->assertNoSmoke();
    snap($page, "recruitment-review-tab-wallets-{$device}");

    // Assets tab — renders through the shared inspection scroll props.
    $switchTab('Assets');
    assetTextVisible($page, 'Applicant Ship');
    assetTextVisible($page, 'Hidden Ship');
    $page->assertSee($known->locatable->name);
    $page->assertDontSee('Recruiter Ship');
    $page->assertNoSmoke();
    snap($page, "recruitment-review-tab-assets-{$device}");

    if ($device === 'iphone') {
        $page->select('select[aria-label="Select a list"]', 'Assets in Unknown Locations');
    } else {
        $page->click('nav[aria-label="Tabs"] > div:last-child');
    }
    assertAssetsScript($page, "!document.body.innerText.includes('Applicant Ship')");
    assetTextVisible($page, 'Hidden Ship');
    $page->assertDontSee($known->locatable->name);
    $page->assertNoSmoke();
    snap($page, "recruitment-review-tab-unknown-assets-{$device}");

    // Corporation History tab — migrated from the axios InfiniteLoadingHelper to a native
    // <InfiniteScroll> over the per-character corporation_history_<id> scroll prop. Assert the
    // rows rendered (deterministic) rather than the corp name (resolved async via resolve.id).
    $switchTab('Corporation History');
    $page->assertNoSmoke();
    $page->assertScript("document.querySelectorAll('#corporation-history-body-{$applicantCharacter->character_id} li').length >= 1");
    snap($page, "recruitment-review-tab-corporation-history-{$device}");

    // Contracts tab — migrated from the axios InfiniteLoadingHelper to a native <InfiniteScroll>
    // over the contracts_<id> scroll prop (no watchlist here → the "All Contracts" sub-tab). Assert
    // the rows rendered (deterministic) rather than an async-resolved entity name.
    $switchTab('Contracts');
    $page->assertNoSmoke();
    $page->assertScript("document.querySelectorAll('#contracts-body-{$applicantCharacter->character_id} > *').length >= 1");
    snap($page, "recruitment-review-tab-contracts-{$device}");
})->with(['desktop', 'iphone']);

it('reviews — a recruiter opens the containers and contracts of an applicant', function (string $device) {
    $character = actingAsCharacter();
    makeRecruiterOfCorporation($character, 'can accept or deny applications');
    openPostingWithStages($character->corporation_id, [['label' => 'Open', 'role' => null]]);
    $application = seedApplicantAtStage($character->corporation_id, 'Jane Applicant', stage: 0);
    $applicant = User::query()->findOrFail($application->applicationable_id);
    makeInspectableDetails(
        CharacterInfo::query()->findOrFail($applicant->main_character_id),
        Location::factory()->for(Station::factory(), 'locatable')->create()->location_id,
    );
    cache()->flush();

    assertInspectableDetailsOpen($device, "/recruitment/application/{$application->id}", 'recruitment-details');
})->with(['desktop', 'iphone']);

it('reviews — the watchlist narrows the locations and their items', function (string $device) {
    $character = actingAsCharacter();
    makeRecruiterOfCorporation($character, 'can accept or deny applications');
    openPostingWithStages($character->corporation_id, [['label' => 'Open', 'role' => null]]);
    $application = seedApplicantAtStage($character->corporation_id, 'Jane Applicant', stage: 0);

    $applicantCharacter = CharacterInfo::query()->firstWhere('name', 'Jane Applicant');
    [$watched, $other] = Location::factory()->count(2)->sequence(fn () => [
        'locatable_id' => Station::factory(),
        'locatable_type' => Station::class,
    ])->create()->all();
    $watchedShip = makeCharacterAsset($applicantCharacter, $watched->location_id, $watched->location_id, ['name' => 'Watched Ship']);
    $watchedShip->update(['root_item_id' => $watchedShip->item_id]);
    makeCharacterAsset($applicantCharacter, $watched->location_id, $watched->location_id, ['name' => 'Boring Ship', 'type_id' => 1]);
    makeCharacterAsset($applicantCharacter, $other->location_id, $other->location_id, ['name' => 'Distant Ship', 'type_id' => 1]);
    Enlistment::query()->findOrFail($character->corporation_id)->types()->attach($watchedShip->type_id);
    cache()->flush();

    $page = deviceVisit($device, "/recruitment/application/{$application->id}");
    $page->waitForText('Jane Applicant');
    if ($device === 'iphone') {
        $page->select('#tabs', 'Assets');
    } else {
        $page->click('[data-tab="Assets"]');
    }

    assetTextVisible($page, 'Watched Ship');
    $page->assertDontSee('Boring Ship');
    $page->assertDontSee($other->locatable->name);
    $page->assertNoSmoke();
    snap($page, "recruitment-review-tab-watchlisted-assets-{$device}");
})->with(['desktop', 'iphone']);

it('reviews — a reviewer dispatches an on-demand character update (fetch, no axios)', function (string $device) {
    $character = actingAsCharacter();
    makeRecruiterOfCorporation($character, 'can accept or deny applications');

    openPostingWithStages($character->corporation_id, [['label' => 'Open', 'role' => null]]);
    $application = seedApplicantAtStage($character->corporation_id, 'Jane Applicant', stage: 0);
    cache()->flush();

    // The applicant header renders an Update control per covered character; the migrated
    // UpdateCharacterComponent dispatches the batch update via useHttp + Wayfinder. Captured on both viewports for the Desktop | iPhone matrix.
    $page = deviceVisit($device, "/recruitment/application/{$application->id}");
    $page->assertNoSmoke();
    $page->waitForText('Jane Applicant');

    // Clicking Update flips the control to its "updating" state; assertNoSmoke afterwards proves the
    // POST to dispatch.batch_update fired cleanly (a broken Wayfinder URL
    // or request would surface as a console error here).
    $page->click('Update');
    $page->waitForText('updating');
    $page->assertNoSmoke();

    snap($page, "recruitment-review-update-character-{$device}");
})->with(['desktop', 'iphone']);

it('reviews — the character update is a button that works with the keyboard', function (string $key) {
    $character = actingAsCharacter();
    makeRecruiterOfCorporation($character, 'can accept or deny applications');

    openPostingWithStages($character->corporation_id, [['label' => 'Open', 'role' => null]]);
    $application = seedApplicantAtStage($character->corporation_id, 'Jane Applicant', stage: 0);
    cache()->flush();

    $page = visit("/recruitment/application/{$application->id}");
    $page->waitForText('Jane Applicant');

    $label = "[...document.querySelectorAll('body *')].find((element) => element.children.length === 0 && element.textContent.trim() === 'Update')";
    waitUntil($page, "{$label} !== undefined");
    expect($page->script("{$label}.closest('button, a, [role=button]')?.tagName ?? {$label}.tagName"))->toBe('BUTTON');

    tabTo($page, buttonLabelled('Update'));
    $page->keys('html > body', $key);
    $page->waitForText('updating');
    $page->assertNoSmoke();
})->with(['Enter', 'Space']);

it('reviews — the contracts tab breaks the names of the parties only between words', function () {
    $character = actingAsCharacter();
    makeRecruiterOfCorporation($character, 'can accept or deny applications');
    openPostingWithStages($character->corporation_id, [['label' => 'Open', 'role' => null]]);
    $application = seedApplicantAtStage($character->corporation_id, 'Jane Applicant', stage: 0);
    makeCharacterContracts(CharacterInfo::query()->firstWhere('name', 'Jane Applicant'), 1);
    cache()->flush();
    $names = "[...document.querySelectorAll('[data-test=\"contract-party\"] h3')]";

    $page = visit("/recruitment/application/{$application->id}");
    $page->waitForText('Jane Applicant');
    $page->click('[data-tab="Contracts"]');
    waitUntil($page, "{$names}.length === 2 && {$names}.every((name) => name.textContent.includes('Applicant'))");

    $lines = $page->script(<<<JS
        {$names}.map((name) => {
            const text = [...name.childNodes].find((node) => node.textContent.includes('Applicant'));
            const start = text.textContent.indexOf('Applicant');
            const range = document.createRange();
            range.setStart(text, start);
            range.setEnd(text, start + 'Applicant'.length);

            return new Set([...range.getClientRects()].map((line) => line.top)).size;
        })
        JS);
    expect($lines)->toBe([1, 1]);
});
