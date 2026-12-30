<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Web\Models\Onboarding;

require_once __DIR__.'/helpers.php';

// Impersonation start/stop via the UI (POST) and via direct GET navigation, which must do nothing.

uses(RefreshDatabase::class);

it('a superuser impersonates a user from the user list and stops again', function (string $device) {
    $character = actingAsCharacter();
    userOfCharacter($character->character_id)->givePermissionTo(Permission::findOrCreate('superuser'));
    makeOnboardedUser('Jane Target');
    cache()->flush();

    $settingsPath = route('server.settings', absolute: false);

    $page = deviceVisit($device, $settingsPath);
    // No assertNoSmoke: the settings page's HorizonStats widget errors under Queue::fake.
    $page->assertSee('Jane Target');

    $page->click('li:has-text("Jane Target") button:has-text("Impersonate")');
    waitUntil($page, "location.pathname === '/home' && document.querySelector('[data-test=impersonating-banner]') !== null");
    $page->assertVisible('@impersonating-banner');
    $page->assertScript("document.querySelector('[data-test=impersonating-banner]').textContent.includes('Jane Target')");
    snap($page, "impersonation-superuser-active-{$device}");

    $page->click('button:has-text("Stop")');
    // Stop returns to the page impersonation was started from.
    waitUntil($page, "location.pathname === '{$settingsPath}' && document.querySelector('[data-test=impersonating-banner]') === null");
    $page->assertSee('Available Settings');
})->with(['desktop', 'iphone']);

it('a recruiter impersonates an applicant from the application review and stops again', function (string $device) {
    $character = actingAsCharacter();
    makeRecruiterOfCorporation($character, 'can accept or deny applications');

    openPostingWithStages($character->corporation_id, [['label' => 'Open', 'role' => null]]);
    $application = seedApplicantAtStage($character->corporation_id, 'Jane Applicant', stage: 0);
    Onboarding::create(['user_id' => $application->applicationable_id]);
    cache()->flush();

    $applicationPath = "/recruitment/application/{$application->id}";

    $page = deviceVisit($device, $applicationPath);
    $page->assertNoSmoke();
    $page->assertSee('Jane Applicant');

    $page->click('button:has-text("Impersonate")');
    waitUntil($page, "location.pathname === '/home' && document.querySelector('[data-test=impersonating-banner]') !== null");
    $page->assertVisible('@impersonating-banner');
    $page->assertScript("document.querySelector('[data-test=impersonating-banner]').textContent.includes('Jane Applicant')");
    snap($page, "impersonation-recruiter-active-{$device}");

    $page->click('button:has-text("Stop")');
    waitUntil($page, "location.pathname === '{$applicationPath}' && document.querySelector('[data-test=impersonating-banner]') === null");
    $page->assertSee('User Application');
})->with(['desktop', 'iphone']);

it('a decision brings the recruiter back to the reviews', function () {
    $character = actingAsCharacter();
    makeRecruiterOfCorporation($character, 'can accept or deny applications');
    openPostingWithStages($character->corporation_id, [['label' => 'Open', 'role' => null]]);
    $application = seedApplicantAtStage($character->corporation_id, 'Jane Applicant', stage: 0);
    Onboarding::create(['user_id' => $application->applicationable_id]);
    cache()->flush();

    $page = visit("/recruitment/application/{$application->id}");
    $page->click('button:has-text("Impersonate")');
    waitUntil($page, "location.pathname === '/home' && document.querySelector('[data-test=impersonating-banner]') !== null");

    $application->update(['status' => 'rejected']);
    $page->script("document.querySelector('a[href$=\"/recruitment\"]').click()");

    waitUntil($page, "location.pathname === '/recruitment/reviews' && document.querySelector('[data-test=impersonating-banner]') === null");
    $page->assertSee('This application is no longer open');
});

it('stops impersonating while the success toast is still visible', function (string $device) {
    $character = actingAsCharacter();
    userOfCharacter($character->character_id)->givePermissionTo(Permission::findOrCreate('superuser'));
    makeOnboardedUser('Jane Target');
    cache()->flush();

    $settingsPath = route('server.settings', absolute: false);

    $page = deviceVisit($device, $settingsPath);
    $page->assertSee('Jane Target');
    $page->click('li:has-text("Jane Target") button:has-text("Impersonate")');
    // The entering toast slides in, so its position only counts once that has finished.
    waitUntil($page, "document.querySelector('[data-test=impersonating-banner]') !== null && document.querySelector('[data-test=toast]')?.getAnimations().length === 0", 4000);
    // Read once: assertScript would retry until the toast is gone.
    $gap = $page->script("document.querySelector('[data-test=impersonating-banner]').getBoundingClientRect().top - document.querySelector('[data-test=toast]').getBoundingClientRect().bottom");
    expect($gap)->toBeGreaterThanOrEqual(0);
    snap($page, "impersonation-toast-{$device}");

    $page->assertVisible('@toast');
    $page->click('button:has-text("Stop")');
    waitUntil($page, "location.pathname === '{$settingsPath}' && document.querySelector('[data-test=impersonating-banner]') === null", 4000);
    // The start toast lives for 10 seconds, so it still being here proves the click did not wait for it.
    $page->assertScript("[...document.querySelectorAll('[data-test=toast]')].some((toast) => toast.textContent.includes('Impersonating Jane Target'))");
})->with(['desktop', 'iphone']);

it('navigating to the start urls does not impersonate', function () {
    $character = actingAsCharacter();
    userOfCharacter($character->character_id)->givePermissionTo(Permission::findOrCreate('superuser'));
    makeRecruiterOfCorporation($character, 'can accept or deny applications');

    $target = makeOnboardedUser('Jane Target');
    openPostingWithStages($character->corporation_id, [['label' => 'Open', 'role' => null]]);
    $application = seedApplicantAtStage($character->corporation_id, 'Jane Applicant', stage: 0);
    Onboarding::create(['user_id' => $application->applicationable_id]);
    cache()->flush();

    $page = visit('/home');
    $page->assertSee('Characters');

    $page->navigate(route('impersonate.start', $target->getKey(), absolute: false));
    $page->navigate(route('impersonate.recruit', ['application_id' => $application->id], absolute: false));

    $page->navigate('/home');
    $page->assertSee('Characters');
    $page->assertNotPresent('@impersonating-banner');
});

it('navigating to the stop url does not end impersonation', function () {
    $character = actingAsCharacter();
    userOfCharacter($character->character_id)->givePermissionTo(Permission::findOrCreate('superuser'));
    makeOnboardedUser('Jane Target');
    cache()->flush();

    $page = visit(route('server.settings', absolute: false));
    $page->assertSee('Jane Target');
    $page->click('li:has-text("Jane Target") button:has-text("Impersonate")');
    waitUntil($page, "location.pathname === '/home' && document.querySelector('[data-test=impersonating-banner]') !== null");

    $page->navigate(route('impersonate.stop', absolute: false));

    $page->navigate('/home');
    $page->assertSee('Characters');
    $page->assertVisible('@impersonating-banner');
    $page->assertScript("document.querySelector('[data-test=impersonating-banner]').textContent.includes('Jane Target')");
});
