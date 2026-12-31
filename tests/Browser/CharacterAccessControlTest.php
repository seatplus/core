<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Seatplus\Auth\Enums\AffiliationType;
use Seatplus\Auth\Models\Permissions\Affiliation;
use Seatplus\Auth\Models\Permissions\Role;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;

require_once __DIR__.'/helpers.php';

/*
 * Create-group wizard browser tests, run against the assembled core app. The discover / configure /
 * moderate flows now live on the unified hub (see RoleHubTest); this file covers the one surface the
 * hub doesn't — the guided creation wizard (/acl/create), which lands on the new group's hub.
 */

uses(RefreshDatabase::class);

it('creates a group through the guided wizard (admin)', function (string $device) {
    $character = actingAsCharacter();
    grantAclAdmin($character->character_id);

    // A real corporation so its applies-to pill renders a real logo (not the CDN placeholder).
    $corporation = CorporationInfo::factory()->create([
        'corporation_id' => 98008630,
        'name' => 'Thunderwaffe',
    ]);

    $page = deviceVisit($device, '/acl/create');
    $page->assertNoSmoke();
    $page->waitForText('New group');

    // Step 1 — Name.
    $page->type('role-name', 'Logistics');
    $page->click('Next');

    // Step 2 — Join method: pick "Managed" (no eligibility step for manual).
    $page->waitForText('Managed');
    $page->click('Managed');
    $page->click('Next');

    // Step — Applies to. The entity pickers are ESI autosuggest (need a live token), so a specific
    // corp can't be selected in a browser test; the real-corp scope is attached via the model below.
    $page->waitForText('Only these');
    $page->click('Next');

    // Step — Permissions: grant one (the list is DB-backed, so this IS driven through the UI).
    $page->waitForText('view access control');
    $page->click('view access control');
    $page->click('Next');
    $page->waitForText('Logistics'); // review summary shows the name

    // Create → lands on the new group's hub.
    $page->click('Create group');
    // The review step already shows the name, so wait for the redirect to the hub: asserting at once
    // races the create request (and the role lookup below then finds nothing).
    waitUntil($page, "location.pathname.startsWith('/acl/hub/')");
    $page->assertScript("document.body.innerText.includes('Logistics')");
    $page->assertNoSmoke();

    // The wizard created the group with the permission; attach the applies-to scope the ESI picker
    // can't set in a test — INVERSE ("everyone except Thunderwaffe") to a real corporation — then
    // reopen the hub so the screenshot shows a fully-configured group (real logo pill + permission).
    $role = Role::firstWhere('name', 'Logistics');
    expect($role->permissions->pluck('name'))->toContain('view access control');
    Affiliation::create([
        'role_id' => $role->id,
        'affiliatable_id' => $corporation->corporation_id,
        'affiliatable_type' => CorporationInfo::class,
        'type' => AffiliationType::INVERSE->value,
    ]);

    $page = deviceVisit($device, '/acl/hub/'.$role->id);
    $page->assertNoSmoke();
    $page->waitForText('Logistics');
    $page->waitForText('Thunderwaffe');
    $page->waitForText('view access control');

    snap($page, "acl-create-wizard-{$device}");
})->with(['desktop', 'iphone']);

it('creates an open-to-all group through the wizard (admin)', function (string $device) {
    $character = actingAsCharacter();
    grantAclAdmin($character->character_id);

    $page = deviceVisit($device, '/acl/create');
    $page->assertNoSmoke();
    $page->waitForText('New group');

    // Step 1 — Name.
    $page->type('role-name', 'Everyone');
    $page->click('Next');

    // Step 2 — Join method: "Self-service" (opt-in → the eligibility step appears).
    $page->waitForText('Self-service');
    $page->click('Self-service');
    $page->click('Next');

    // Step — Eligibility: toggle "Anyone can join" (Doomheim sentinel).
    $page->waitForText('Anyone can join');
    $page->click('Anyone can join');
    $page->click('Next');

    // Step — Applies to: toggle "Everything".
    $page->waitForText('Everything');
    $page->click('Everything');
    $page->click('Next');

    // Step — Permissions (leave empty) → Review.
    $page->click('Next');
    $page->waitForText('Everyone'); // review summary shows the name

    // Create → lands on the new group's hub.
    $page->click('Create group');
    // The review step already shows the name, so wait for the redirect to the hub: asserting at once
    // races the create request (and the role lookup below then finds nothing).
    waitUntil($page, "location.pathname.startsWith('/acl/hub/')");
    $page->assertScript("document.body.innerText.includes('Everyone')");
    $page->assertNoSmoke();

    snap($page, "acl-create-wizard-everyone-{$device}");
})->with(['desktop', 'iphone']);

it('shows what the server refuses in the wizard', function () {
    $character = actingAsCharacter();
    grantAclAdmin($character->character_id);
    $toReview = function (mixed $page, string $visibleText): void {
        foreach (range(1, 4) as $step) {
            $page->click('Next');
        }
        $page->waitForText($visibleText);
    };

    $page = visit('/acl/create');
    $page->waitForText('New group');
    $page->type('role-name', 'Logistics');
    $toReview($page, 'Review the group before creating it.');

    rewriteNextRequest($page, '"permissions":[]', '"permissions":["no-such-permission"]');
    $page->click('Create group');
    $page->waitForText('The selected permissions.0 is invalid.');

    rewriteNextRequest($page, '"name":"Logistics"', '"name":""');
    $page->click('Create group');
    waitUntil($page, "document.getElementById('role-name') !== null");
    $page->waitForText('The name field is required.');
    $page->assertScript("document.getElementById('role-name').getAttribute('aria-invalid')", 'true');
    $page->assertScript("document.getElementById(document.getElementById('role-name').getAttribute('aria-describedby'))?.textContent.trim()", 'The name field is required.');
    $page->assertNoJavaScriptErrors();

    expect(Role::query()->where('name', 'Logistics')->exists())->toBeFalse();
});
