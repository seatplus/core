<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Seatplus\Auth\Models\Permissions\Affiliation;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Auth\Models\Permissions\Role;
use Seatplus\Auth\Models\User;
use Seatplus\Eveapi\Models\Assets\Asset;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Character\CharacterRole;
use Seatplus\Eveapi\Models\Wallet\WalletJournal;
use Seatplus\Web\Http\Controllers\Queue\DispatchJobController;

require_once __DIR__.'/helpers.php';

/*
 * SlideOver browser tests — the two slide-over surfaces that sit on the character/corporation
 * pages, both run against the real assembled core app:
 *
 *  1. The "Update" (dispatch) sidebar — lists the entities whose ESI data the user can refresh,
 *     split into owned ("Your characters"/"Your corporations", eager) and "Affiliated …" (lazy).
 *  2. The "Select character/corporation" entity picker — the axios/Ziggy-free rewrite that lists
 *     the entities the user may view. The affiliated list is NOT fetched up front: it rides on the
 *     lazily-resolved `affiliatedEntities` Inertia shared prop and is pulled in via <WhenVisible>
 *     only once the slide-over opens and the list scrolls into view. You tick a subset, and on close
 *     the picker navigates the page with `character_ids[]`/`corporation_ids[]` so the list filters.
 *
 * Both open their panel in a dialog outside the page's own content, so panel-scoped assertions
 * (slideOverShows) tell the panel apart from the page's own character/corporation cards.
 * Provisioning helpers (actingAsCharacter / giveCorporationRole) live in the synced browser Pest.php.
 */

uses(RefreshDatabase::class);

/** A JS expression: whether the open panel shows $text, which the page may show as well. */
function slideOverShows(string $text): string
{
    return "(document.querySelector('[data-test=slide-over]')?.innerText ?? '').includes(".json_encode($text).')';
}

/*
 * --- "Update" (dispatch) sidebar -------------------------------------------------------------
 */

it('lists the user\'s own character in the update sidebar', function (string $device) {
    $character = actingAsCharacter();
    updateRefreshTokenWithScopes($character->refreshToken, config('eveapi.scopes.character.wallet'));

    $page = deviceVisit($device, '/character/wallets');
    $page->assertNoSmoke();

    $page->click('Update');
    $page->waitForText('Your characters');
    $page->assertScript(slideOverShows($character->name));

    snap($page, "dispatch-owned-character-{$device}");
})->with(['desktop', 'iphone']);

it('dispatches an update and follows its batch until it is finished', function () {
    $character = actingAsCharacter();
    updateRefreshTokenWithScopes($character->refreshToken, config('eveapi.scopes.character.wallet'));

    $page = visit('/character/wallets');
    $page->click('Update');
    $page->waitForText('job can be dispatched');
    $page->script("document.querySelector('[data-test=slide-over] li button').click()");
    $page->assertPresent('[data-test=slide-over] .animate-spin');

    DB::table('job_batches')->update(['pending_jobs' => 0, 'finished_at' => now()->timestamp]);

    $page->assertPresent('[data-test=slide-over] [data-test="job-finished"]');
    $page->assertNoSmoke();
});

it('reveals an affiliated (non-owned) character only when the affiliated section is expanded', function (string $device) {
    $character = actingAsCharacter();
    updateRefreshTokenWithScopes($character->refreshToken, config('eveapi.scopes.character.wallet'));
    $user = User::whereMainCharacterId($character->character_id)->sole();

    // A second character owned by someone else — the acting user does not own it.
    $affiliated_owner = Event::fakeFor(fn () => User::factory()->create());
    $affiliated_character = $affiliated_owner->characters->first();
    updateRefreshTokenWithScopes($affiliated_character->refreshToken, config('eveapi.scopes.character.wallet'));

    // Grant the acting user real access to it: a role carrying the wallet permission with
    // an `allowed` affiliation to that character. GetAffiliatedIds then resolves it as
    // affiliated (not owned).
    $role = Role::create(['name' => 'Wallet affiliation']);
    $role->givePermissionTo(Permission::findOrCreate(config('eveapi.permissions.'.WalletJournal::class)));
    Affiliation::create([
        'role_id' => $role->id,
        'affiliatable_id' => $affiliated_character->character_id,
        'affiliatable_type' => CharacterInfo::class,
        'type' => 'allowed',
    ]);
    $user->assignRole($role);

    $page = deviceVisit($device, '/character/wallets');
    $page->assertNoSmoke();

    $page->click('Update');
    $page->waitForText('Your characters');

    // Owned section shows the user's own character; the affiliated one isn't in the
    // sidebar yet (it also renders as a page card, hence the scope).
    $page->assertScript(slideOverShows($character->name));
    $page->assertScript('! '.slideOverShows($affiliated_character->name));

    // Expanding the affiliated section lazily loads the non-owned character into the sidebar.
    $page->click('Affiliated characters');
    $page->assertScript(slideOverShows($affiliated_character->name));

    snap($page, "dispatch-affiliated-character-{$device}");
})->with(['desktop', 'iphone']);

it('lists the corporation in the update sidebar on a corporation-scoped page', function (string $device) {
    $character = actingAsCharacter();

    // Director grants access to the corporation wallet page; Accountant satisfies the
    // dispatch corp-wallet role filter (required_corporation_role = Accountant / Junior_Accountant).
    CharacterRole::updateOrCreate(
        ['character_id' => $character->character_id],
        ['roles' => ['Director', 'Accountant']],
    );
    updateRefreshTokenWithScopes($character->refreshToken, config('eveapi.scopes.corporation.wallet'));

    $page = deviceVisit($device, '/corporation/wallet');
    $page->assertNoSmoke();

    $page->click('Update');
    $page->waitForText('Your corporations');
    $page->assertScript(slideOverShows($character->corporation->name));

    snap($page, "dispatch-owned-corporation-{$device}");
})->with(['desktop', 'iphone']);

/*
 * --- Entity picker ("Select character") — axios/Ziggy-free rewrite ---------------------------
 *
 * The assets page is used because its permission ('assets') maps to the CharacterInfo `assets()`
 * relation the controller filters on with `->has($permission)`, so a character with an asset is
 * listed. Both characters get an asset for that reason.
 */

it('picks a character in the entity slide-over and filters the page by the selection', function (string $device) {
    $owned = actingAsCharacter();
    Asset::factory()->create([
        'assetable_id' => $owned->character_id,
        'assetable_type' => CharacterInfo::class,
    ]);

    $user = User::whereMainCharacterId($owned->character_id)->sole();

    // A second character the acting user does NOT own, made viewable through a role carrying the
    // assets permission with an `allowed` affiliation to it — so GetAffiliatedIds resolves it and
    // it appears in the picker alongside the owned character.
    $affiliatedOwner = Event::fakeFor(fn () => User::factory()->create());
    $affiliated = $affiliatedOwner->characters->first();
    Asset::factory()->create([
        'assetable_id' => $affiliated->character_id,
        'assetable_type' => CharacterInfo::class,
    ]);

    $role = Role::create(['name' => 'Assets affiliation']);
    $role->givePermissionTo(Permission::findOrCreate(config('eveapi.permissions.'.Asset::class)));
    Affiliation::create([
        'role_id' => $role->id,
        'affiliatable_id' => $affiliated->character_id,
        'affiliatable_type' => CharacterInfo::class,
        'type' => 'allowed',
    ]);
    $user->assignRole($role);

    $page = deviceVisit($device, '/character/assets');
    $page->assertNoSmoke();

    // The affiliated list is lazy: before the picker opens, its slide-over (and the <WhenVisible>
    // inside it) is not mounted, so the `affiliatedEntities` shared prop has never been requested
    // and neither character is present in the teleported panel. The panel is absent here — the
    // pages render their own character cards, hence the scope.
    $page->assertScript('! '.slideOverShows($owned->name));
    $page->assertScript('! '.slideOverShows($affiliated->name));

    // Open the picker: the SlideOver opens in a dialog, and <WhenVisible> fires a partial
    // reload for the `affiliatedEntities` prop once the list scrolls into view — loading both
    // characters on demand (WhenVisible fired) rather than eagerly on page load.
    $page->click('Select Character');
    $page->waitForText('Select character');
    $page->waitForText($owned->name);
    $page->assertScript(slideOverShows($owned->name));
    $page->assertScript(slideOverShows($affiliated->name));

    snap($page, "entity-picker-open-{$device}");

    // Tick the owned character, then close the panel — closing unmounts EntitySelection, whose
    // beforeUnmount navigates with the selection. Both actions scoped to the panel so the
    // page's own character cards can't be hit by accident.
    $page->script('(() => { const el = [...document.querySelectorAll("[data-test=slide-over] li")].find((li) => li.innerText.includes('.json_encode($owned->name).')); if (el) { el.querySelector("button").click(); } })()');
    $page->script('document.querySelector(\'[data-test=slide-over] button[aria-label="Close panel"]\')?.click()');

    // The page reloads filtered to the picked character: its id is in the query string, the
    // non-selected one is not, and the "has selection" dot is now rendered.
    $page->assertScript('window.location.search.includes("character_ids")');
    $page->assertScript('window.location.search.includes('.json_encode((string) $owned->character_id).')');
    $page->assertScript('! window.location.search.includes('.json_encode((string) $affiliated->character_id).')');
    $page->assertScript('!! document.querySelector("[data-test=has-selection]")');

    snap($page, "entity-picker-selection-applied-{$device}");
})->with(['desktop', 'iphone']);

/*
 * --- Keyboard and state ----------------------------------------------------------------------
 */

/** A JS expression for the button in the slide-over entry of $name. */
function slideOverEntryButton(string $name): string
{
    return "[...document.querySelectorAll('[data-test=slide-over] li button')].find((button) => button.closest('li').innerText.includes(".json_encode($name).'))';
}

/** Counts the dispatch requests, because the server answers a second one without another batch. */
function countDispatchRequests(int &$count): void
{
    Event::listen(RouteMatched::class, function (RouteMatched $event) use (&$count) {
        if ($event->route->getActionName() === DispatchJobController::class.'@dispatch') {
            $count++;
        }
    });
}

/** Opens the character picker of the assets page with $character in it. */
function openCharacterPicker(CharacterInfo $character): mixed
{
    Asset::factory()->create([
        'assetable_id' => $character->character_id,
        'assetable_type' => CharacterInfo::class,
    ]);

    $page = visit('/character/assets');
    $page->click('Select Character');
    waitUntil($page, slideOverShows($character->name));

    return $page;
}

it('dispatches a ready entry once with the keyboard', function (string $key) {
    $character = actingAsCharacter();
    updateRefreshTokenWithScopes($character->refreshToken, config('eveapi.scopes.character.wallet'));
    $dispatchCount = 0;
    countDispatchRequests($dispatchCount);

    $page = visit('/character/wallets');
    $page->click('Update');
    waitUntil($page, slideOverShows('job can be dispatched'));

    tabToWithVisibleFocus($page, slideOverEntryButton($character->name));
    pressOnFocused($page, $key);

    waitUntil($page, "document.querySelector('[data-test=slide-over] .animate-spin') !== null");
    // A second request would follow within the same moment.
    $page->wait(1);
    expect($dispatchCount)->toBe(1);
    $page->assertNoSmoke();
})->with(['Enter', 'Space']);

it('dispatches a ready entry once with the mouse', function (string $target) {
    $character = actingAsCharacter();
    updateRefreshTokenWithScopes($character->refreshToken, config('eveapi.scopes.character.wallet'));
    $dispatchCount = 0;
    countDispatchRequests($dispatchCount);

    $page = visit('/character/wallets');
    $page->click('Update');
    waitUntil($page, slideOverShows('job can be dispatched'));
    $page->click($target);

    waitUntil($page, "document.querySelector('[data-test=slide-over] .animate-spin') !== null");
    // A second request would follow within the same moment.
    $page->wait(1);
    expect($dispatchCount)->toBe(1);
})->with(['row' => '[data-test=slide-over] li', 'button' => '[data-test=slide-over] li button']);

it('selects and deselects a character with the keyboard', function (string $key) {
    $character = actingAsCharacter();
    $page = openCharacterPicker($character);
    $button = slideOverEntryButton($character->name);

    tabToWithVisibleFocus($page, $button);
    $page->assertScript("({$button}).getAttribute('aria-pressed') !== 'true'");

    pressOnFocused($page, $key);
    waitUntil($page, "({$button}).getAttribute('aria-pressed') === 'true'");

    pressOnFocused($page, $key);
    waitUntil($page, "({$button}).getAttribute('aria-pressed') !== 'true'");

    pressOnFocused($page, $key);
    waitUntil($page, "({$button}).getAttribute('aria-pressed') === 'true'");

    $page->click('[data-test=slide-over] button[aria-label="Close panel"]');
    waitUntil($page, 'window.location.search.includes('.json_encode((string) $character->character_id).')');
    $page->assertNoSmoke();
})->with(['Enter', 'Space']);

it('toggles a character once per mouse click', function (string $target) {
    $character = actingAsCharacter();
    $page = openCharacterPicker($character);

    $page->click($target);
    $page->click('[data-test=slide-over] button[aria-label="Close panel"]');

    // Two toggles would leave the selection empty and the URL without the id.
    waitUntil($page, 'window.location.search.includes('.json_encode((string) $character->character_id).')');
})->with(['row' => '[data-test=slide-over] li', 'button' => '[data-test=slide-over] li button']);

it('shows a stored selection as pressed', function () {
    $character = actingAsCharacter();
    Asset::factory()->create([
        'assetable_id' => $character->character_id,
        'assetable_type' => CharacterInfo::class,
    ]);

    $page = visit("/character/assets?character_ids[]={$character->character_id}");
    $page->click('Select Character');
    waitUntil($page, slideOverShows($character->name));

    waitUntil($page, '('.slideOverEntryButton($character->name).")?.getAttribute('aria-pressed') === 'true'", 3000);
});

it('gives the search of the entity picker an id of its own', function () {
    actingAsCharacter();

    $page = visit('/character/assets');
    $page->waitForText('Character Assets');
    $page->click('Select Character');
    waitUntil($page, "!! document.querySelector('[data-test=slide-over] input[type=search]')", 3000);

    $page->assertPresent('main #search');
    expect(duplicateIds($page))->toBe([]);
});
