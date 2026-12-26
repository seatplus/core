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
