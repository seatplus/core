<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Seatplus\Auth\Models\AccessControl\RoleMembership;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;

require_once __DIR__.'/helpers.php';

/*
 * Unified role hub browser tests, run against the assembled core app. Covers the 3 management
 * personas (admin / moderator / member) across each hub surface — the index, and the Overview,
 * Members and Configure tabs — plus the eligible-non-member and non-member cases on the index.
 * Tabs are reached by ?tab= so the tests also prove the gate: a persona that requests a tab it may
 * not see falls back to Overview. Provisioning via actingAsCharacter() (core tests/Pest.php).
 */

uses(RefreshDatabase::class);

// ═══ Index (/acl/hub) ═════════════════════════════════════════════════════════════════════════

it('index — an admin sees all groups with a configure gear', function (string $device) {
    $character = actingAsCharacter();
    // No view permission granted: the broadened index gate admits admins on `administrate` alone.
    grantAclAdmin($character->character_id);
    makeManualRole('Ops Team');

    $page = deviceVisit($device, '/acl/hub');
    $page->assertNoSmoke();

    $page->waitForText('All groups');
    $page->waitForText('Ops Team');
    $page->assertScript("!!document.querySelector('a[title=\"Configure\"]')");

    snap($page, "hub-index-admin-{$device}");
})->with(['desktop', 'iphone']);

it('index — a moderator sees their group with a manage-members gear', function (string $device) {
    $character = actingAsCharacter();
    // No view permission: a per-role moderator reaches the index via the broadened gate.
    $user = userOfCharacter($character->character_id);
    $role = makeManualRole('Recruiters');
    addRoleMember($role, $user, moderator: true);

    $page = deviceVisit($device, '/acl/hub');
    $page->assertNoSmoke();

    $page->waitForText('My groups');
    $page->waitForText('Recruiters');
    $page->assertScript("!!document.querySelector('a[title=\"Manage members\"]')");
    $page->assertScript("!document.querySelector('a[title=\"Configure\"]')");

    snap($page, "hub-index-moderator-{$device}");
})->with(['desktop', 'iphone']);

it('index — a member sees their group with a leave action and no gear', function (string $device) {
    $character = actingAsCharacter();
    $user = grantAclView($character->character_id);
    $role = makeManualRole('Fleet Wing');
    addRoleMember($role, $user);

    $page = deviceVisit($device, '/acl/hub');
    $page->assertNoSmoke();

    $page->waitForText('My groups');
    $page->waitForText('Fleet Wing');
    $page->assertSee('Leave');
    $page->assertScript("!document.querySelector('a[title=\"Configure\"]') && !document.querySelector('a[title=\"Manage members\"]')");

    snap($page, "hub-index-member-{$device}");
})->with(['desktop', 'iphone']);

it('index — an eligible non-member can join a self-service group', function (string $device) {
    $character = actingAsCharacter();
    grantAclView($character->character_id);
    makeOptInRoleForCorporation('Fleet Operations', $character->corporation_id);

    $page = deviceVisit($device, '/acl/hub');
    $page->assertNoSmoke();

    $page->waitForText('Available to join');
    $page->waitForText('Fleet Operations');
    $page->assertSee('Join');
    $page->assertScript("!document.querySelector('a[title=\"Configure\"]') && !document.querySelector('a[title=\"Manage members\"]')");

    snap($page, "hub-index-eligible-{$device}");
})->with(['desktop', 'iphone']);

it('index — a non-member does not see a group they cannot join', function (string $device) {
    $character = actingAsCharacter();
    grantAclView($character->character_id);
    makeManualRole('Secret Ops');

    $page = deviceVisit($device, '/acl/hub');
    $page->assertNoSmoke();

    $page->waitForText('Group hub');
    $page->assertDontSee('Secret Ops');

    snap($page, "hub-index-nonmember-{$device}");
})->with(['desktop', 'iphone']);

// ═══ Overview tab ═════════════════════════════════════════════════════════════════════════════

it('overview — an admin sees all three tabs', function (string $device) {
    $character = actingAsCharacter();
    grantAclAdmin($character->character_id);
    $role = makeManualRole('Directors');

    $page = deviceVisit($device, '/acl/hub/'.$role->id);
    $page->assertNoSmoke();

    $page->waitForText('Overview');
    $page->assertSee('Members');
    $page->assertSee('Configure');

    snap($page, "hub-overview-admin-{$device}");
})->with(['desktop', 'iphone']);

it('overview — a moderator sees the members tab but not configure', function (string $device) {
    $character = actingAsCharacter();
    $user = userOfCharacter($character->character_id);
    $role = makeOnRequestRole('Logistics');
    addRoleMember($role, $user, moderator: true);

    $page = deviceVisit($device, '/acl/hub/'.$role->id);
    $page->assertNoSmoke();

    $page->waitForText('Overview');
    $page->assertSee('Members');
    $page->assertDontSee('Configure');

    snap($page, "hub-overview-moderator-{$device}");
})->with(['desktop', 'iphone']);

it('overview — a member sees only overview with a leave action', function (string $device) {
    $character = actingAsCharacter();
    $user = userOfCharacter($character->character_id);
    $role = makeManualRole('Fleet Wing');
    addRoleMember($role, $user);

    $page = deviceVisit($device, '/acl/hub/'.$role->id);
    $page->assertNoSmoke();

    $page->waitForText('Overview');
    $page->assertSee('Leave');
    $page->assertDontSee('Configure');

    snap($page, "hub-overview-member-{$device}");
})->with(['desktop', 'iphone']);

// ═══ Members tab (?tab=members) ═══════════════════════════════════════════════════════════════

it('members — an admin can approve a pending application', function (string $device) {
    $character = actingAsCharacter();
    grantAclAdmin($character->character_id);
    $role = makeOnRequestRole('Recruiters');
    $applicant = makeApplicant($role, 'Hopeful Pilot');
    RoleMembership::create([
        'role_id' => $role->id,
        'entity_type' => CorporationInfo::class,
        'entity_id' => $applicant->corporation->corporation_id,
    ]);

    $page = deviceVisit($device, '/acl/hub/'.$role->id.'?tab=members');
    $page->assertNoSmoke();

    $page->waitForText('Pending applications');
    $page->waitForText('Hopeful Pilot');
    $page->click('Approve');
    waitUntil($page, "document.body.innerText.includes('No pending applications.')", 5000);
    $page->assertScript("(document.body.innerText.includes('Members') && document.body.innerText.includes('Hopeful Pilot'))");
    $page->assertNoSmoke();

    snap($page, "hub-members-admin-{$device}");
})->with(['desktop', 'iphone']);

it('members — a moderator sees the applications to review', function (string $device) {
    $character = actingAsCharacter();
    $user = userOfCharacter($character->character_id);
    $role = makeOnRequestRole('Recruiters');
    addRoleMember($role, $user, moderator: true);
    makeApplicant($role, 'Hopeful Pilot');

    $page = deviceVisit($device, '/acl/hub/'.$role->id.'?tab=members');
    $page->assertNoSmoke();

    $page->waitForText('Pending applications');
    $page->waitForText('Hopeful Pilot');
    $page->assertSee('Approve');

    snap($page, "hub-members-moderator-{$device}");
})->with(['desktop', 'iphone']);

it('members — a member is redirected to overview and sees no management', function (string $device) {
    $character = actingAsCharacter();
    $user = userOfCharacter($character->character_id);
    $role = makeManualRole('Fleet Wing');
    addRoleMember($role, $user);

    // Requests the members tab but may not manage → the hub falls back to Overview.
    $page = deviceVisit($device, '/acl/hub/'.$role->id.'?tab=members');
    $page->assertNoSmoke();

    $page->waitForText('Overview');
    $page->assertSee('Leave');
    $page->assertDontSee('Pending applications');
    $page->assertDontSee('No members yet.');

    snap($page, "hub-members-member-{$device}");
})->with(['desktop', 'iphone']);

// ═══ Configure tab (?tab=configure) ═══════════════════════════════════════════════════════════

it('configure — an admin sees the configuration form', function (string $device) {
    $character = actingAsCharacter();
    grantAclAdmin($character->character_id);
    $role = makeManualRole('Directors');

    $page = deviceVisit($device, '/acl/hub/'.$role->id.'?tab=configure');
    $page->assertNoSmoke();

    // Distinctive configure-form section headings.
    $page->waitForText('Membership');
    $page->assertSee('Authorization');
    $page->assertSee('Delete group');

    snap($page, "hub-configure-admin-{$device}");
})->with(['desktop', 'iphone']);

it('configure — an admin grants a permission that is not in the database yet', function (string $device) {
    $character = actingAsCharacter();
    grantAclAdmin($character->character_id);
    $role = makeManualRole('Auditors');

    $page = deviceVisit($device, '/acl/hub/'.$role->id.'?tab=configure');
    $page->waitForText('Authorization');

    $page->assertSee('queue.manager');
    $page->assertDontSee('corporation_history');
    $page->fill('input[placeholder="Filter permissions…"]', 'wallet');
    $page->assertDontSee('queue.manager');
    $page->check('input[value="wallet_journals"]');
    snap($page, "hub-configure-permissions-{$device}");

    $page->click('Save');
    $page->assertScript("! location.search.includes('tab=')");
    $page->navigate('/acl/hub/'.$role->id);
    $page->waitForText('wallet_journals');
    $page->assertNoSmoke();

    expect($role->refresh()->hasPermissionTo('wallet_journals'))->toBeTrue();
})->with(['desktop', 'iphone']);

it('configure — groups the permissions and hides the groups without a match', function (string $device) {
    $character = actingAsCharacter();
    grantAclAdmin($character->character_id);
    $role = makeManualRole('Auditors');
    $role->givePermissionTo(Permission::findOrCreate('view example plugin'));
    $groups = "[...document.querySelectorAll('fieldset > legend')].map((legend) => legend.textContent.trim())";

    $page = deviceVisit($device, "/acl/hub/{$role->id}?tab=configure");
    $page->waitForText('Authorization');
    $page->assertScript($groups, ['Character', 'Character and corporation', 'Corporation', 'Personnel', 'Administration', 'Other']);
    $page->assertScript("document.querySelector('input[value=\"view example plugin\"]').closest('fieldset').querySelector('legend').textContent.trim()", 'Other');
    $page->assertSee('1 selected');
    expect(sidewaysOverflow($page))->toBe([0, 0]);
    $page->script("document.querySelector('fieldset').parentElement.scrollIntoView({ block: 'center' })");
    snap($page, "hub-configure-permission-groups-{$device}");

    $page->fill('input[placeholder="Filter permissions…"]', 'no such permission');
    $page->waitForText('No matching permissions.');
    $page->assertScript($groups, []);

    $page->fill('input[placeholder="Filter permissions…"]', 'MEMBER');
    $page->assertDontSee('No matching permissions.');
    $page->assertScript($groups, ['Corporation', 'Personnel']);
    $page->check('input[value="view member tracking"]');
    $page->assertSee('2 selected');

    $page->click('Save');
    waitUntil($page, "! location.search.includes('tab=')");
    $page->assertNoSmoke();

    expect($role->refresh()->permissions->pluck('name')->all())->toEqualCanonicalizing(['view example plugin', 'view member tracking']);
})->with(['desktop', 'iphone']);

it('configure — a moderator cannot configure and lands on overview', function (string $device) {
    $character = actingAsCharacter();
    $user = userOfCharacter($character->character_id);
    $role = makeOnRequestRole('Logistics');
    addRoleMember($role, $user, moderator: true);

    $page = deviceVisit($device, '/acl/hub/'.$role->id.'?tab=configure');
    $page->assertNoSmoke();

    $page->waitForText('Overview');
    $page->assertDontSee('Authorization');
    $page->assertDontSee('Delete group');

    snap($page, "hub-configure-moderator-{$device}");
})->with(['desktop', 'iphone']);

it('configure — a member cannot configure and lands on overview', function (string $device) {
    $character = actingAsCharacter();
    $user = userOfCharacter($character->character_id);
    $role = makeManualRole('Fleet Wing');
    addRoleMember($role, $user);

    $page = deviceVisit($device, '/acl/hub/'.$role->id.'?tab=configure');
    $page->assertNoSmoke();

    $page->waitForText('Overview');
    $page->assertDontSee('Authorization');

    snap($page, "hub-configure-member-{$device}");
})->with(['desktop', 'iphone']);

// ═══ Accessibility and errors ═════════════════════════════════════════════════════════════════

/** A JS expression for the switch whose accessible name is $name. */
function hubSwitch(string $name): string
{
    return "[...document.querySelectorAll('main [role=switch]')].find((element) => ".accessibleName('element').' === '.json_encode($name).')';
}

it('hub — the breadcrumb leads back to the overview of all groups', function (string $device) {
    $character = actingAsCharacter();
    grantAclAdmin($character->character_id);
    $role = makeManualRole('Directors');
    $breadcrumbs = "[...document.querySelectorAll('nav[aria-label=Breadcrumb] a')].filter((link) => link.checkVisibility())";

    foreach (["/acl/hub/{$role->id}" => 'Directors', '/acl/create' => 'New group'] as $url => $text) {
        $page = deviceVisit($device, $url);
        $page->waitForText($text);

        expect($page->script("{$breadcrumbs}.map((link) => [link.textContent.trim(), new URL(link.href).pathname])"))
            ->toBe([['Group hub', '/acl/hub']], $url);
    }

    $page->script("{$breadcrumbs}[0].click()");
    waitUntil($page, "location.pathname === '/acl/hub'");
})->with(['desktop', 'iphone']);

it('overview — shows the name and the type of the group once', function () {
    $character = actingAsCharacter();
    grantAclAdmin($character->character_id);
    $role = makeManualRole('Directors');

    $page = visit('/acl/hub/'.$role->id);
    $page->waitForText('Moderators add and remove members by hand.');
    $page->assertSee('Not a member');

    expect($page->script("[...document.querySelectorAll('h1, h2, h3, h4')].filter((heading) => heading.textContent.trim() === 'Directors').length"))->toBe(1)
        ->and($page->script("[...document.querySelectorAll('[data-test=role-type]')].map((badge) => badge.textContent.trim())"))->toBe(['Managed']);
});

it('hub — the tabs and the gear can be used without a mouse', function () {
    $character = actingAsCharacter();
    grantAclAdmin($character->character_id);
    $role = makeManualRole('Directors');
    $currentTabs = "[...document.querySelectorAll('main nav [aria-current=page]')].map((tab) => tab.textContent.trim()).join()";

    $page = visit('/acl/hub/'.$role->id);
    $page->waitForText('Overview');
    $page->assertScript($currentTabs, 'Overview');

    tabToWithVisibleFocus($page, buttonLabelled('Members'));
    pressOnFocused($page, 'Enter');
    $page->waitForText('No members yet.');
    $page->assertScript($currentTabs, 'Members');

    $page = visit('/acl/hub');
    $gear = "document.querySelector('a[title=\"Configure\"]')";
    tabToWithVisibleFocus($page, $gear);
    $page->assertScript(accessibleName($gear), 'Configure');
});

it('members — a user is found and added with the keyboard', function () {
    $character = actingAsCharacter();
    grantAclAdmin($character->character_id);
    $role = makeManualRole('Directors');
    $user = makeOnboardedUser('Hopeful Pilot');
    $picker = "document.querySelector('main section input[role=combobox]')";

    $page = visit("/acl/hub/{$role->id}?tab=members");
    $page->waitForText('No members yet.');
    $page->assertScript("{$picker} !== null");
    $page->assertScript(accessibleName($picker), 'Search by character name…');
    $page->script("{$picker}.dataset.test = 'member-picker'");

    $page->type('@member-picker', 'Nobody');
    $page->waitForText('No results');

    $page->type('@member-picker', 'Hopeful');
    waitUntil($page, "document.querySelectorAll('[role=option]').length === 1");
    pressOnFocused($page, 'Escape');
    waitUntil($page, "document.querySelectorAll('[role=option]').length === 0", 3000);
    $page->assertScript("document.activeElement === {$picker}");

    $page->type('@member-picker', 'Hopeful P');
    waitUntil($page, "document.querySelectorAll('[role=option]').length === 1");
    pressOnFocused($page, 'ArrowDown');
    pressOnFocused($page, 'Enter');

    waitUntil($page, "[...document.querySelectorAll('main li')].some((row) => row.textContent.includes('Hopeful Pilot') && row.textContent.includes('Remove'))");
    $page->assertScript("{$picker}.value", '');
    $page->assertScript("document.activeElement === {$picker}");
    $page->assertNoSmoke();

    expect($role->roleMemberships()->where('entity_id', $user->id)->exists())->toBeTrue();
});

it('members — a late answer does not replace the newer one', function () {
    $character = actingAsCharacter();
    grantAclAdmin($character->character_id);
    $role = makeManualRole('Directors');
    makeOnboardedUser('Alpha Pilot');
    makeOnboardedUser('Alpine Skier');

    $page = visit("/acl/hub/{$role->id}?tab=members");
    $page->waitForText('No members yet.');
    $page->script("document.querySelector('main section input').dataset.test = 'member-picker'");
    holdRequests($page, 'name=Alp(?![a-z])');

    $page->type('@member-picker', 'Alp');
    waitUntil($page, 'window.heldRequests.size === 1');
    $page->type('@member-picker', 'Alpha');
    $page->waitForText('Alpha Pilot');

    releaseRequests($page);

    $page->assertSee('Alpha Pilot');
    $page->assertDontSee('Alpine Skier');
});

it('members — Enter adds nobody while the answer to a longer name is missing', function () {
    $character = actingAsCharacter();
    grantAclAdmin($character->character_id);
    $role = makeManualRole('Directors');
    makeOnboardedUser('Alpha Pilot');
    makeOnboardedUser('Alpine Skier');

    $page = visit("/acl/hub/{$role->id}?tab=members");
    $page->waitForText('No members yet.');
    $page->script("document.querySelector('main section input').dataset.test = 'member-picker'");
    holdRequests($page, 'name=Alpine');

    $page->type('@member-picker', 'Alp');
    $page->waitForText('Alpha Pilot');
    $page->type('@member-picker', 'Alpine');
    waitUntil($page, 'window.heldRequests.size === 1');
    $page->keys('@member-picker', 'Enter');
    releaseRequests($page);
    $page->waitForText('Alpine Skier');

    expect($role->roleMemberships()->count())->toBe(0);

    $page->keys('@member-picker', 'Enter');
    waitUntil($page, "! document.body.innerText.includes('No members yet.')");
    $page->assertSee('Alpine Skier');
    $page->assertDontSee('Alpha Pilot');
});

it('members — a moderator of a manual group finds and adds a user', function () {
    $character = actingAsCharacter();
    $role = makeManualRole('Fleet Wing');
    addRoleMember($role, userOfCharacter($character->character_id), moderator: true);
    makeOnboardedUser('Hopeful Pilot');

    $page = visit("/acl/hub/{$role->id}?tab=members");
    $page->waitForText('Moderators');
    $page->script("document.querySelector('main section input[role=combobox]').dataset.test = 'member-picker'");
    $page->type('@member-picker', 'Hopeful');
    $page->waitForText('Hopeful Pilot');
    $page->keys('@member-picker', 'Enter');

    waitUntil($page, "[...document.querySelectorAll('main li')].some((row) => row.textContent.includes('Hopeful Pilot') && row.textContent.includes('Remove'))");
    expect($role->roleMemberships()->count())->toBe(2);
});

it('members — nobody is added by hand where members join on their own', function () {
    $character = actingAsCharacter();
    grantAclAdmin($character->character_id);
    $role = makeOnRequestRole('Logistics');

    $page = visit("/acl/hub/{$role->id}?tab=members");
    $page->waitForText('No members yet.');

    // The remaining search belongs to the moderators.
    $page->assertScript("[...document.querySelectorAll('main section')].filter((section) => section.querySelector('input[role=combobox]')).map((section) => section.querySelector('h2').textContent.trim()).join() === 'Moderators'");
});

it('configure — a rejected name gets the focus', function () {
    $character = actingAsCharacter();
    grantAclAdmin($character->character_id);
    $role = makeManualRole('Directors');

    $page = visit("/acl/hub/{$role->id}?tab=configure");
    $page->waitForText('Request to join');
    $page->fill('#role-name', '');
    $page->click('Save');

    waitUntil($page, "document.activeElement?.id === 'role-name'");
});

it('configure — the join method is a radio group for the keyboard', function () {
    $character = actingAsCharacter();
    grantAclAdmin($character->character_id);
    $role = makeManualRole('Directors');
    $checked = "[...document.querySelectorAll('main input[type=radio], main [role=radio]')].filter((radio) => radio.checked ?? radio.getAttribute('aria-checked') === 'true')";
    $name = "{$checked}.map((radio) => (radio.closest('label') ?? radio).textContent.trim()).join()";

    $page = visit("/acl/hub/{$role->id}?tab=configure");
    $page->waitForText('Request to join');
    $page->assertScript("{$name}.startsWith('Managed')");

    tabToWithVisibleFocusIn($page, "{$checked}[0]", "({$checked}[0].closest('label') ?? {$checked}[0])");
    pressOnFocused($page, 'ArrowDown');
    waitUntil($page, "{$checked}.length === 1 && ! {$name}.startsWith('Managed')", 3000);

    $page->click('Self-service');
    waitUntil($page, "{$name}.startsWith('Self-service')", 3000);
    $page->waitForText('Anyone can join');
});

it('configure — every switch and label belongs to something', function (string $device) {
    $character = actingAsCharacter();
    grantAclAdmin($character->character_id);
    $role = makeOptInRoleForCorporation('The Honourable Interstellar Logistics Group', $character->corporation_id);

    $page = deviceVisit($device, "/acl/hub/{$role->id}?tab=configure");
    $page->waitForText('Anyone can join');

    expect($page->script("[...document.querySelectorAll('main label')].filter((label) => ! label.control).map((label) => label.textContent.trim())"))->toBe([])
        ->and($page->script("document.querySelectorAll('main :is(button, a, label) :is(button, a)').length"))->toBe(0)
        ->and(sidewaysOverflow($page))->toBe([0, 0]);

    foreach ([
        'Anyone can join' => 'Every user is eligible, regardless of their corporation or alliance.',
        'Everything' => 'The group\'s permissions apply to every character, corporation and alliance.',
    ] as $title => $help) {
        $switch = hubSwitch($title);
        $page->assertScript("!! {$switch}");
        $page->assertScript("document.getElementById({$switch}.getAttribute('aria-describedby'))?.textContent.trim()", $help);

        $page->click($title);
        waitUntil($page, "{$switch}.getAttribute('aria-checked') === 'true'", 3000);
    }
})->with(['desktop', 'iphone']);

it('configure — shows an error of the name at its field and other errors above the button', function () {
    $character = actingAsCharacter();
    grantAclAdmin($character->character_id);
    $role = makeManualRole('Directors');

    $page = visit("/acl/hub/{$role->id}?tab=configure");
    $page->waitForText('Authorization');

    rewriteNextRequest($page, '"name":"Directors"', '"name":["Directors"]');
    $page->click('Save');
    $page->waitForText('The name field must be a string.');
    $page->assertScript("document.getElementById('role-name').getAttribute('aria-invalid')", 'true');
    $page->assertScript("document.getElementById(document.getElementById('role-name').getAttribute('aria-describedby'))?.textContent.trim()", 'The name field must be a string.');

    rewriteNextRequest($page, '"permissions":[]', '"permissions":["no-such-permission"]');
    $page->click('Save');
    $page->waitForText('The selected permissions.0 is invalid.');
    $page->assertNoJavaScriptErrors();
});
