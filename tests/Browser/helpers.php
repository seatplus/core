<?php

use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Queue;
use Pest\Browser\Api\PendingAwaitablePage;
use Pest\Browser\Enums\Device;
use Pest\Browser\Playwright\Playwright;
use Seatplus\Auth\Enums\RoleType;
use Seatplus\Auth\Models\AccessControl\RoleMembership;
use Seatplus\Auth\Models\CharacterUser;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Auth\Models\Permissions\Role;
use Seatplus\Auth\Models\User;
use Seatplus\Eveapi\Models\Application;
use Seatplus\Eveapi\Models\Assets\Asset;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Character\CharacterRole;
use Seatplus\Eveapi\Models\Contacts\Contact;
use Seatplus\Eveapi\Models\Contracts\Contract;
use Seatplus\Eveapi\Models\Contracts\ContractItem;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;
use Seatplus\Eveapi\Models\Corporation\CorporationMemberTracking;
use Seatplus\Eveapi\Models\Recruitment\ApplicationLogs;
use Seatplus\Eveapi\Models\Skills\Skill;
use Seatplus\Eveapi\Models\Skills\SkillQueue;
use Seatplus\Eveapi\Models\SsoScopes;
use Seatplus\Eveapi\Models\Universe\Category;
use Seatplus\Eveapi\Models\Universe\Group;
use Seatplus\Eveapi\Models\Universe\Location;
use Seatplus\Eveapi\Models\Universe\Station;
use Seatplus\Eveapi\Models\Universe\Type;
use Seatplus\Eveapi\Models\Wallet\WalletJournal;
use Seatplus\Web\Models\Onboarding;
use Seatplus\Web\Models\Recruitment\Enlistment;
use Seatplus\Web\Models\Recruitment\EnlistmentReviewRound;

/*
|--------------------------------------------------------------------------
| Browser suite helpers
|--------------------------------------------------------------------------
|
| Every browser test file `require_once`s this one shared file.
|
| require_once is idempotent, so a single definition is safe even when the
| suite loads many test files in one run.
|
*/

/* ---------------------------------------------------------------- viewport + capture */

/**
 * Visit $url on the given viewport ("desktop" or "iphone").
 */
function deviceVisit(string $device, string $url, array $options = []): mixed
{
    // iPhone: build a persistent page at the mobile viewport the same way visit() builds the
    // desktop one, so the page loads mobile from the start (no desktop-load-then-resize reflow,
    // no per-call re-navigation like ->on()->iPhone15()).
    if ($device === 'iphone') {
        return new PendingAwaitablePage(
            Playwright::defaultBrowserType(),
            Device::IPHONE_15,
            $url,
            $options,
        );
    }

    return visit($url, $options);
}

/**
 * Settle before screenshotting: flip lazy EVE-image portraits/logos to eager so off-screen
 * (full-page) images fetch, wait for the network to go idle, then capture — so screenshots show
 * resolved images instead of loading placeholders. Best-effort: a slow/absent image won't fail.
 */
function snap($page, string $name): void
{
    $page->script("document.querySelectorAll('img').forEach((i) => { i.loading = 'eager'; });");
    $page->waitForEvent('networkidle');
    $page->screenshot(true, $name);

    $unreadable = ['light' => unreadableElements($page)];

    $page->script("document.documentElement.classList.add('dark')");
    // Colours fade and the chart redraws.
    $page->wait(0.4);
    $page->screenshot(true, "{$name}-dark");
    $unreadable['dark'] = unreadableElements($page);
    $page->script("document.documentElement.classList.remove('dark')");

    expect($unreadable)->toBe(['light' => [], 'dark' => []], "{$name} has too little contrast");
}

/**
 * Lists visible texts below a contrast of 4.5:1 and icons below 3:1 (WCAG AA).
 *
 * @return list<string>
 */
function unreadableElements($page): array
{
    return $page->script(<<<'JS'
        (() => {
            const context = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
            const rgba = (color) => {
                context.clearRect(0, 0, 1, 1);
                context.fillStyle = color;
                context.fillRect(0, 0, 1, 1);
                return [...context.getImageData(0, 0, 1, 1).data];
            };
            const channel = (value) => value / 255 <= 0.03928 ? value / 255 / 12.92 : ((value / 255 + 0.055) / 1.055) ** 2.4;
            const luminance = ([r, g, b]) => 0.2126 * channel(r) + 0.7152 * channel(g) + 0.0722 * channel(b);
            const blend = (top, bottom) => [0, 1, 2].map((i) => top[i] * top[3] / 255 + bottom[i] * (1 - top[3] / 255));
            const background = (element) => element
                ? blend(rgba(getComputedStyle(element).backgroundColor), background(element.parentElement))
                : [255, 255, 255];
            const contrast = (element, behind) => {
                const { color } = getComputedStyle(element, element.matches(':placeholder-shown') ? '::placeholder' : null);
                const bottom = background(behind);
                const [dark, light] = [luminance(blend(rgba(color), bottom)), luminance(bottom)].sort((a, b) => a - b);
                return (light + 0.05) / (dark + 0.05);
            };
            const isVisible = (element) => {
                const { width, height } = element.getBoundingClientRect();
                return width >= 2 && height >= 2 && element.checkVisibility({ opacityProperty: true, visibilityProperty: true })
                    && ! element.closest('.sr-only, :disabled, [aria-disabled=true]');
            };
            const hasText = (element) => element.matches('input:not([type=checkbox], [type=radio]), textarea, select')
                || [...element.childNodes].some((node) => node.nodeType === Node.TEXT_NODE && node.textContent.trim());

            return [...document.querySelectorAll('body *')].filter(isVisible).flatMap((element) => {
                const isIcon = element.tagName === 'svg';
                if (! isIcon && (element.closest('svg') || ! hasText(element))) {
                    return [];
                }
                const ratio = contrast(element, isIcon ? element.parentElement : element);
                return ratio < (isIcon ? 3 : 4.5)
                    ? [`${ratio.toFixed(2)} ${element.tagName} "${element.textContent.trim().slice(0, 30)}" ${element.getAttribute('class') ?? ''}`]
                    : [];
            });
        })()
    JS);
}

/** Counts the rendered columns, implicit ones included, of the closest grid around $element (a JS expression). */
function gridColumnCount($page, string $element): ?int
{
    return $page->script(<<<JS
        (() => {
            let grid = {$element};
            while (grid && getComputedStyle(grid).display !== 'grid') grid = grid.parentElement;

            return grid ? getComputedStyle(grid).gridTemplateColumns.split(' ').length : null;
        })()
        JS);
}

/**
 * How far the document and <main> scroll sideways, because the layout clips a page that is too wide.
 *
 * @return list<int>
 */
function sidewaysOverflow($page): array
{
    return $page->script(<<<'JS'
        [document.documentElement, document.querySelector('main')].map((element) => Math.max(0, element.scrollWidth - element.clientWidth))
        JS);
}

/**
 * The $texts that $container (a JS expression) does not show in full, also if they are missing.
 *
 * @param  list<string>  $texts
 * @return list<string>
 */
function cutTexts($page, string $container, array $texts): array
{
    $texts = json_encode($texts);

    return $page->script(<<<JS
        (() => {
            const container = {$container};
            const walker = document.createTreeWalker(container, NodeFilter.SHOW_TEXT);
            const nodes = [];
            while (walker.nextNode()) nodes.push(walker.currentNode);

            const boxOf = (node) => {
                const range = document.createRange();
                range.selectNodeContents(node);

                return range.getBoundingClientRect();
            };
            const isCut = (node) => {
                const text = boxOf(node);
                for (let element = node.parentElement; element; element = element === container ? null : element.parentElement) {
                    const box = element.getBoundingClientRect();
                    const clips = element === container || getComputedStyle(element).overflowX !== 'visible';
                    if (clips && (text.right > box.right + 1 || text.left < box.left - 1 || text.bottom > box.bottom + 1)) return true;
                }

                return false;
            };

            return {$texts}.filter((text) => {
                const shown = nodes.filter((node) => node.textContent.includes(text) && boxOf(node).width > 0);

                return shown.length === 0 || shown.some(isCut);
            });
        })()
        JS);
}

/** A JS expression for the first button whose text is exactly $label. */
function buttonLabelled(string $label): string
{
    return "[...document.querySelectorAll('button')].find((button) => button.textContent.trim() === ".json_encode($label).')';
}

/** Presses Tab until $element (a JS expression) has the focus. */
function tabTo($page, string $element, int $maxPresses = 80): void
{
    for ($press = 0; $press < $maxPresses; $press++) {
        $page->keys('html > body', 'Tab');

        if ($page->script("document.activeElement === ({$element})")) {
            return;
        }
    }

    test()->fail("The Tab key does not reach {$element}.");
}

/** A JS expression for the outline and box shadow of $element, without the parts nobody can see. */
function visibleOutlineAndShadow(string $element): string
{
    return <<<JS
        ((element) => {
            const style = getComputedStyle(element);
            const isTransparent = (value) => /rgba\([^)]*, 0\)|\/ 0\)|transparent/.test(value);
            const hasOutline = style.outlineStyle !== 'none' && parseFloat(style.outlineWidth) > 0 && ! isTransparent(style.outlineColor);
            const shadows = style.boxShadow
                .split(/,(?![^(]*\))/)
                .map((shadow) => shadow.trim())
                .filter((shadow) => shadow !== 'none' && ! isTransparent(shadow));

            return JSON.stringify([hasOutline ? style.outline : null, shadows]);
        })({$element})
        JS;
}

/** Tabs to $element (a JS expression) and expects that it looks different with the focus. */
function tabToWithVisibleFocus($page, string $element): void
{
    $indicator = visibleOutlineAndShadow($element);
    waitUntil($page, "!! ({$element})", 3000);
    $unfocused = $page->script($indicator);

    tabTo($page, $element);

    // The ring may fade in.
    waitUntil($page, "{$indicator} !== ".json_encode($unfocused), 2000);
}

/** A JS expression for the switch $name in the group with the heading $group. */
function scopeSwitch(string $group, string $name): string
{
    $accessibleName = accessibleName('element');

    return <<<JS
        ((heading) => {
            let group = heading?.parentElement;
            while (group && ! group.querySelector('[role=switch]')) group = group.parentElement;

            return [...group?.querySelectorAll('[role=switch]') ?? []].find((element) => {$accessibleName} === '{$name}');
        })([...document.querySelectorAll('main *')].find((element) => element.children.length === 0 && element.textContent.trim() === '{$group}'))
        JS;
}

/** Presses $key on the element that has the focus. */
function pressOnFocused($page, string $key): void
{
    $page->keys('html > body', $key);
}

/** A JS expression for every focus indicator on $container (a JS expression) and what it contains. */
function outlinesAndShadowsIn(string $container): string
{
    $outlineAndShadow = visibleOutlineAndShadow('element');

    return "((container) => JSON.stringify([container, ...container.querySelectorAll('*')].map((element) => {$outlineAndShadow})))({$container})";
}

/** Tabs to $element (a JS expression) and expects that $container around it looks different with the focus. */
function tabToWithVisibleFocusIn($page, string $element, string $container): void
{
    waitUntil($page, "!! ({$element})", 3000);
    $unfocused = $page->script(outlinesAndShadowsIn($container));

    tabTo($page, $element);

    waitUntil($page, outlinesAndShadowsIn($container).' !== '.json_encode($unfocused), 2000);
}

/** A JS expression for the accessible name of $element (a JS expression), without the title as a fallback. */
function accessibleName(string $element): string
{
    return <<<JS
        ((element) => {
            const labelledBy = (element.getAttribute('aria-labelledby') ?? '').split(' ').map((id) => document.getElementById(id)?.textContent ?? '').join(' ');
            const labels = [...(element.labels ?? [])].map((label) => label.textContent).join(' ');
            const ownText = element.matches('input, select, textarea') ? '' : element.textContent;

            return [labelledBy, element.getAttribute('aria-label') ?? '', labels, ownText].map((name) => name.trim()).find(Boolean) ?? '';
        })({$element})
        JS;
}

/** @return list<string> the ids that several elements of the page share */
function duplicateIds($page): array
{
    return $page->script(<<<'JS'
        [...document.querySelectorAll('[id]')].map((element) => element.id).filter((id, index, ids) => ids.indexOf(id) !== index)
        JS);
}

/** @return list<string> */
function firstLevelHeadings($page): array
{
    return $page->script("[...document.querySelectorAll('h1')].map((heading) => heading.textContent.trim().replace(/\\s+/g, ' '))");
}

/** Holds back every request whose URL and headers match $pattern (a JS regex) until releaseRequests(). */
function holdRequests($page, string $pattern): void
{
    $pattern = json_encode($pattern);

    $page->script(<<<JS
        (() => {
            const { open, setRequestHeader, send, abort } = XMLHttpRequest.prototype;
            const descriptions = new WeakMap();
            window.heldRequests = new Map();
            window.holdsRequests = true;

            XMLHttpRequest.prototype.open = function (method, url, ...rest) {
                descriptions.set(this, String(url));
                return open.call(this, method, url, ...rest);
            };
            XMLHttpRequest.prototype.setRequestHeader = function (name, value) {
                descriptions.set(this, descriptions.get(this) + ' ' + name + ': ' + value);
                return setRequestHeader.call(this, name, value);
            };
            XMLHttpRequest.prototype.send = function (body) {
                if (window.holdsRequests && new RegExp({$pattern}).test(descriptions.get(this))) {
                    window.heldRequests.set(this, () => send.call(this, body));
                    return;
                }
                send.call(this, body);
            };
            // A request that was never sent would not report that it was cancelled.
            XMLHttpRequest.prototype.abort = function () {
                window.heldRequests.delete(this) ? this.dispatchEvent(new ProgressEvent('abort')) : abort.call(this);
            };
        })()
        JS);
}

/** Sends the held requests and waits until the page has handled and rendered the answers. */
function releaseRequests($page): void
{
    $page->assertScript(<<<'JS'
        () => {
            window.holdsRequests = false;
            const requests = [...window.heldRequests];
            window.heldRequests.clear();
            const answers = requests.map(([request, send]) => new Promise((resolve) => {
                request.addEventListener('loadend', () => requestAnimationFrame(() => requestAnimationFrame(() => resolve())));
                send();
            }));

            return Promise.all(answers).then(() => true);
        }
        JS);
}

/** Replaces $search by $replacement in the next request body that contains it, to get an error the form itself prevents. */
function rewriteNextRequest($page, string $search, string $replacement): void
{
    [$search, $replacement] = [json_encode($search), json_encode($replacement)];

    $page->script(<<<JS
        (() => {
            const send = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.send = function (body) {
                if (! String(body).includes({$search})) return send.call(this, body);
                XMLHttpRequest.prototype.send = send;
                send.call(this, body.replace({$search}, () => {$replacement}));
            };
        })()
        JS);
}

/* -------------------------------------------------------------------- provisioning */

// actingAsCharacter / giveCorporationRole historically lived in core's ROOT tests/Pest.php (the one
// file Pest auto-loads). While that definition is being retired in favour of this shared file, both
// can be present at once — e.g. a web PR's browser job runs these tests against a core checkout whose
// Pest.php still declares them. Guard only these two so they coexist without a redeclare fatal; the
// rest of the helpers below never existed in Pest.php and need no guard.
if (! function_exists('actingAsCharacter')) {
    /**
     * Provision a logged-in user owning a single controlled character and return it.
     *
     * We create ONE CharacterInfo (its factory builds the affiliation/refresh-token/role)
     * linked as the main character rather than User::factory(), whose two-character graph
     * has intermittently-colliding CharacterAffiliation ids and renders pages blank. Queue
     * is faked so character-creation model events don't dispatch real ESI jobs.
     */
    function actingAsCharacter(): CharacterInfo
    {
        Queue::fake();

        // Use a real EVE character id so images.evetech.net serves an actual portrait in browser-test
        // screenshots instead of the generic default it returns for fabricated ids. Pick one from the
        // pool (real GSF members) not already taken in this RefreshDatabase-isolated test — so repeated
        // logins/characters vary — and fall back to the factory's random id if the pool is exhausted.
        $realCharacterIds = Arr::shuffle([240070320, 197343093, 1319140135, 92081232, 94391213, 887625289, 1435633555, 1809892636]);
        $availableCharacterIds = array_values(array_diff(
            $realCharacterIds,
            CharacterInfo::query()->pluck('character_id')->all()
        ));

        $character = CharacterInfo::factory()
            ->create($availableCharacterIds ? ['character_id' => $availableCharacterIds[0]] : []);

        $user = new User;
        $user->main_character_id = $character->character_id;
        $user->save();

        CharacterUser::create([
            'user_id' => $user->getKey(),
            'character_id' => $character->character_id,
            'character_owner_hash' => sha1((string) $character->character_id),
        ]);

        Onboarding::create(['user_id' => $user->getKey()]);

        test()->actingAs($user);

        return $character;
    }
}

if (! function_exists('giveCorporationRole')) {
    /**
     * Give a character an in-game corporation role (Director by default), which grants the
     * owning user corp-scoped access. CharacterInfo::factory() already creates an empty
     * CharacterRole, so update it in place.
     */
    function giveCorporationRole(CharacterInfo $character, string $role = 'Director'): void
    {
        CharacterRole::updateOrCreate(
            ['character_id' => $character->character_id],
            ['roles' => [$role]],
        );
    }
}

/**
 * A real EVE character id (verified CEO) so images.evetech.net serves a real portrait in
 * screenshots instead of the generic default it returns for fabricated ids. Picks one not yet
 * used in this (RefreshDatabase-isolated) test; falls back to a random id if the pool is spent.
 */
function realCharacterId(): int
{
    $pool = [197343093, 1319140135, 92081232, 1191750472, 94391213, 887625289, 1435633555, 1809892636];
    $available = array_values(array_diff($pool, CharacterInfo::query()->pluck('character_id')->all()));

    return $available[0] ?? fake()->unique()->numberBetween(9000000, 98000000);
}

/**
 * Attach an additional owned character to the same user that owns $existing, so a browser test
 * can exercise the multi-character case — character-scoped pages aggregate over / render per every
 * character the logged-in user owns, not just the main. Returns the newly attached character.
 */
function attachOwnedCharacter(CharacterInfo $existing): CharacterInfo
{
    $user = CharacterUser::query()
        ->where('character_id', $existing->character_id)
        ->firstOrFail()
        ->user;

    $character = CharacterInfo::factory()->create(['character_id' => realCharacterId()]);

    CharacterUser::create([
        'user_id' => $user->getKey(),
        'character_id' => $character->character_id,
        'character_owner_hash' => sha1((string) $character->character_id),
    ]);

    return $character;
}

/** Logs in a user who may see and change every setting. */
function actingAsSuperuser(): CharacterInfo
{
    $character = actingAsCharacter();
    userOfCharacter($character->character_id)->givePermissionTo(Permission::findOrCreate('superuser'));
    cache()->flush();

    return $character;
}

/**
 * The user account that owns $characterId.
 */
function userOfCharacter(int $characterId): User
{
    return CharacterUser::query()->where('character_id', $characterId)->firstOrFail()->user;
}

/* ----------------------------------------------------------------- slide-over assertions */

/**
 * Both slide-overs teleport into <div id="destination">, outside the page's own content. The
 * pages also render a card per character/corporation with the same name, so page-wide assertSee
 * can't tell the panel apart — this scopes an assertion to #destination.
 */
function slideOverSees(string $text): string
{
    return "(document.querySelector('#destination')?.innerText ?? '').includes(".json_encode($text).')';
}

/* ------------------------------------------------------------------- access-control groups */

/**
 * Grant the character's user the "view access control" permission.
 */
function grantAclView(int $characterId): User
{
    $user = userOfCharacter($characterId);
    $user->givePermissionTo(Permission::findOrCreate('view access control'));

    return $user;
}

/**
 * Grant the character's user the "administrate access control groups" permission.
 */
function grantAclAdmin(int $characterId): User
{
    $user = userOfCharacter($characterId);
    $user->givePermissionTo(Permission::findOrCreate('administrate access control groups'));

    return $user;
}

function makeManualRole(string $name): Role
{
    $role = Role::query()->findOrFail(Role::create(['name' => $name])->id);
    $role->update(['type' => RoleType::MANUAL]);

    return $role;
}

function makeOnRequestRole(string $name): Role
{
    $role = Role::query()->findOrFail(Role::create(['name' => $name])->id);
    $role->update(['type' => RoleType::ON_REQUEST]);

    return $role;
}

function makeOptInRoleForCorporation(string $name, int $corporationId): Role
{
    $role = Role::query()->findOrFail(Role::create(['name' => $name])->id);
    $role->update(['type' => RoleType::OPT_IN]);

    RoleMembership::create([
        'role_id' => $role->id,
        'entity_type' => CorporationInfo::class,
        'entity_id' => $corporationId,
    ]);

    return $role;
}

/** Give $user an active membership of $role (optionally as a moderator). */
function addRoleMember(Role $role, User $user, bool $moderator = false): void
{
    RoleMembership::create([
        'role_id' => $role->id,
        'entity_type' => User::class,
        'entity_id' => $user->getKey(),
        'status' => 'active',
        'can_moderate' => $moderator,
    ]);
}

/** Seed a distinct user (named character) with a pending application to $role. */
function makeApplicant(Role $role, string $name): CharacterInfo
{
    $character = CharacterInfo::factory()->create(['name' => $name]);

    $user = new User;
    $user->main_character_id = $character->character_id;
    $user->save();

    CharacterUser::create([
        'user_id' => $user->getKey(),
        'character_id' => $character->character_id,
        'character_owner_hash' => sha1((string) $character->character_id),
    ]);

    RoleMembership::create([
        'role_id' => $role->id,
        'entity_type' => User::class,
        'entity_id' => $user->getKey(),
        'status' => 'pending',
    ]);

    return $character;
}

/* -------------------------------------------------------------------------- observation */

/** Grant the acting user observation access to their corporation (permission + director role). */
function makeObserverOfCorporation(CharacterInfo $character): User
{
    $user = userOfCharacter($character->character_id);
    $user->givePermissionTo(Permission::findOrCreate('view member compliance'));

    CharacterRole::updateOrCreate(
        ['character_id' => $character->character_id],
        ['roles' => ['Director']],
    );

    return $user;
}

/** Configure the corporation with SSO scopes (so it is observable) and member-tracking activity. */
function seedObservableCorporation(CharacterInfo $character): void
{
    SsoScopes::updateOrCreate(
        ['morphable_id' => $character->corporation_id],
        [
            'morphable_type' => CorporationInfo::class,
            'type' => 'default',
            'selected_scopes' => ['esi-assets.read_assets.v1'],
        ],
    );

    CorporationMemberTracking::updateOrCreate(
        ['corporation_id' => $character->corporation_id, 'character_id' => $character->character_id],
        ['logon_date' => now()->subDay(), 'start_date' => now()->subMonths(3)],
    );
}

/* -------------------------------------------------------------------------- recruitment */

function makeControlGroup(string $name): Role
{
    return Role::query()->findOrFail(Role::create(['name' => $name])->id);
}

function addGroupMember(Role $role, User $user): void
{
    RoleMembership::create([
        'role_id' => $role->id,
        'entity_type' => User::class,
        'entity_id' => $user->getKey(),
        'status' => 'active',
    ]);
    $user->assignRole($role);
}

/** Grant the acting user recruiter access to their corporation (permission + director role). */
function makeRecruiterOfCorporation(CharacterInfo $character, string $permission): User
{
    $user = userOfCharacter($character->character_id);
    $user->givePermissionTo(Permission::findOrCreate($permission));

    CharacterRole::updateOrCreate(
        ['character_id' => $character->character_id],
        ['roles' => ['Director']],
    );

    return $user;
}

/**
 * @param  array<int, array{label: string, role: ?Role}>  $stages
 */
function openPostingWithStages(int $corporationId, array $stages): void
{
    Enlistment::query()->updateOrCreate(['corporation_id' => $corporationId], ['type' => 'user']);

    foreach ($stages as $position => $stage) {
        EnlistmentReviewRound::query()->updateOrCreate(
            ['corporation_id' => $corporationId, 'position' => $position],
            ['label' => $stage['label'], 'role_id' => $stage['role']?->id],
        );
    }
}

/** Create an applicant with an open application to $corporationId, already advanced to $stage. */
function seedApplicantAtStage(int $corporationId, string $name, int $stage = 0): Application
{
    $character = CharacterInfo::factory()->create(['character_id' => realCharacterId(), 'name' => $name]);

    $user = new User;
    $user->main_character_id = $character->character_id;
    $user->save();

    CharacterUser::create([
        'user_id' => $user->getKey(),
        'character_id' => $character->character_id,
        'character_owner_hash' => sha1((string) $character->character_id),
    ]);

    $application = Application::query()->create([
        'corporation_id' => $corporationId,
        'applicationable_type' => User::class,
        'applicationable_id' => $user->getKey(),
    ]);

    // Each recorded decision advances the application one stage.
    for ($i = 0; $i < $stage; $i++) {
        ApplicationLogs::query()->create([
            'application_id' => $application->id,
            'causer_type' => User::class,
            'causer_id' => $user->getKey(),
            'type' => 'decision',
            'comment' => '',
        ]);
    }

    return $application;
}

/**
 * Poll $condition (a JS expression) in the page until it holds, failing after $timeoutMs.
 *
 * Needed after anything that fires an Inertia request (a <Link method="post"> click, router.post):
 * click() returns as soon as the element is clicked, and assertSee/assertScript/assertPathIs read
 * the page once, with no retry, so asserting straight away races the request.
 */
function waitUntil($page, string $condition, int $timeoutMs = 10000): void
{
    $page->assertScript(<<<JS
        () => new Promise((resolve) => {
            const deadline = Date.now() + {$timeoutMs};
            const poll = () => {
                if ({$condition}) return resolve(true);
                if (Date.now() > deadline) return resolve(false);
                setTimeout(poll, 50);
            };
            poll();
        })
        JS);
}

/** An onboarded user with one main character named $name (no redirect into onboarding on login). */
function makeOnboardedUser(string $name): User
{
    $character = CharacterInfo::factory()->create(['character_id' => realCharacterId(), 'name' => $name]);

    $user = new User;
    $user->main_character_id = $character->character_id;
    $user->save();

    CharacterUser::create([
        'user_id' => $user->getKey(),
        'character_id' => $character->character_id,
        'character_owner_hash' => sha1((string) $character->character_id),
    ]);

    Onboarding::create(['user_id' => $user->getKey()]);

    return $user;
}

/* ---------------------------------------------------------------------- domain seeders */

/**
 * Give $owner one character-type contact and return the contacted character. The contact_id is a
 * real EVE character (its own factory CharacterInfo + CharacterAffiliation), so the row's
 * EntityByIdBlock resolves the name/portrait offline via resolve.id. The contact is attached to
 * the owner (contactable), which is what the index() `has('contacts')` filter keys off of.
 */
function makeCharacterContact(CharacterInfo $owner): CharacterInfo
{
    $contactCharacter = CharacterInfo::factory()->create(['character_id' => realCharacterId()]);

    Contact::factory()->create([
        'contactable_id' => $owner->character_id,
        'contactable_type' => CharacterInfo::class,
        'contact_id' => $contactCharacter->character_id,
        'contact_type' => 'character',
        'standing' => 10.0,
    ]);

    return $contactCharacter;
}

/**
 * Create $count contracts owned by (attached to) $character and return them. Defaults
 * model a personal, unaccepted (outstanding) contract issued to and assigned to the
 * character itself, so every id the row renders (issuer/assignee) resolves offline
 * from the DB. Override e.g. acceptor_id/status for the accepted case.
 *
 * @param  array<string, mixed>  $overrides
 * @return Collection<int, Contract>
 */
function makeCharacterContracts(CharacterInfo $character, int $count, array $overrides = []): Collection
{
    // Share supporting records across the whole batch. Left to its defaults the Contract
    // factory spins up a fresh Location→Station→System and a CorporationInfo per contract,
    // and those random universe/corp ids collide (e.g. universe_systems_pkey) once enough
    // rows are created. Create them once and reuse the ids.
    $contracts = Contract::factory()->count($count)->create(array_merge([
        'issuer_id' => $character->character_id,
        'assignee_id' => $character->character_id,
        'for_corporation' => false,
        'acceptor_id' => 0,
        'status' => 'outstanding',
        'issuer_corporation_id' => CorporationInfo::factory()->create()->corporation_id,
        'start_location_id' => Location::factory()->withStation()->create()->location_id,
        'end_location_id' => Location::factory()->withStation()->create()->location_id,
    ], $overrides));

    $character->contracts()->syncWithoutDetaching($contracts->pluck('contract_id')->all());

    return $contracts;
}

/**
 * Ensure a real published skill Type (backed by a real Group in the "Skill" category, id 16)
 * exists and return it. Skills render their type.name and group.name (the card header), so real
 * EVE ids/names make the screenshot read like an in-game skill sheet. Uses the factories (which
 * bypass mass-assignment guarding) + existence checks so a type/group/category is created once
 * and shared across skills — never firstOrCreate on the guarded universe models.
 *
 * @param  array{type: int, type_name: string, group: int, group_name: string}  $skill
 */
function makeSkillType(array $skill): Type
{
    // Category 16 = "Skill" for every trainable skill in EVE.
    if (! Category::query()->whereKey(16)->exists()) {
        Category::factory()->create(['category_id' => 16, 'name' => 'Skill', 'published' => true]);
    }
    if (! Group::query()->whereKey($skill['group'])->exists()) {
        Group::factory()->create(['group_id' => $skill['group'], 'category_id' => 16, 'name' => $skill['group_name'], 'published' => true]);
    }

    return Type::query()->whereKey($skill['type'])->first()
        ?? Type::factory()->create(['type_id' => $skill['type'], 'group_id' => $skill['group'], 'name' => $skill['type_name'], 'published' => true]);
}

/**
 * Seed a small, deterministic skill sheet for $character: two trained skills in the "Gunnery"
 * group and one in "Spaceship Command", plus one skill actively training in the queue (a future
 * finish_date so it survives the controller's `finish_date >= now()` filter). Returns the type
 * name of the queued skill so the caller can assert it renders in the Skill Queue card.
 */
function seedCharacterSkills(CharacterInfo $character): string
{
    $gunnery = makeSkillType(['type' => 3300, 'type_name' => 'Gunnery', 'group' => 255, 'group_name' => 'Gunnery']);
    $smallHybrid = makeSkillType(['type' => 3301, 'type_name' => 'Small Hybrid Turret', 'group' => 255, 'group_name' => 'Gunnery']);
    $spaceshipCommand = makeSkillType(['type' => 3327, 'type_name' => 'Spaceship Command', 'group' => 257, 'group_name' => 'Spaceship Command']);

    foreach ([$gunnery, $smallHybrid, $spaceshipCommand] as $type) {
        Skill::factory()->create([
            'character_id' => $character->character_id,
            'skill_id' => $type->type_id,
            'active_skill_level' => 5,
            'trained_skill_level' => 5,
            'skillpoints_in_skill' => 256_000,
        ]);
    }

    // One skill actively training — future finish_date so the skillQueue deferred prop returns it.
    $queued = makeSkillType(['type' => 3302, 'type_name' => 'Small Projectile Turret', 'group' => 255, 'group_name' => 'Gunnery']);
    SkillQueue::factory()->create([
        'character_id' => $character->character_id,
        'skill_id' => $queued->type_id,
        'queue_position' => 0,
        'finished_level' => 5,
        'start_date' => now()->subDay()->format('Y-m-d H:i:s'),
        'finish_date' => now()->addDays(3)->format('Y-m-d H:i:s'),
    ]);

    return $queued->name;
}

/**
 * Create one named asset owned by $character at $locationId (rooted at $rootLocationId).
 * It gets a real published Type backed by a real Group so the ItemDetails page — whose
 * LocationSlot dereferences asset.type.name / asset.type.group.name without a null-guard —
 * renders cleanly.
 *
 * @param  array<string, mixed>  $overrides
 */
function makeCharacterAsset(CharacterInfo $character, int $locationId, int $rootLocationId, array $overrides = []): Asset
{
    // Real EVE type/group/category so images.evetech.net serves a real item image (ships →
    // 'render', minerals → 'icon') instead of the generic default it returns for fabricated ids.
    // Shared via firstOrCreate so many assets can reuse a type (as real inventories do).
    $realType = fake()->randomElement([
        ['type' => 587, 'type_name' => 'Rifter', 'group' => 25, 'group_name' => 'Frigate', 'category' => 6, 'category_name' => 'Ship'],
        ['type' => 24698, 'type_name' => 'Drake', 'group' => 419, 'group_name' => 'Combat Battlecruiser', 'category' => 6, 'category_name' => 'Ship'],
        ['type' => 638, 'type_name' => 'Raven', 'group' => 27, 'group_name' => 'Battleship', 'category' => 6, 'category_name' => 'Ship'],
        ['type' => 34, 'type_name' => 'Tritanium', 'group' => 18, 'group_name' => 'Mineral', 'category' => 4, 'category_name' => 'Material'],
    ]);

    // Use the factories (they bypass mass-assignment guarding) + existence checks so a real
    // type/group/category is created once and shared across assets.
    if (! Category::query()->whereKey($realType['category'])->exists()) {
        Category::factory()->create(['category_id' => $realType['category'], 'name' => $realType['category_name'], 'published' => true]);
    }
    if (! Group::query()->whereKey($realType['group'])->exists()) {
        Group::factory()->create(['group_id' => $realType['group'], 'category_id' => $realType['category'], 'name' => $realType['group_name'], 'published' => true]);
    }
    $type = Type::query()->whereKey($realType['type'])->first()
        ?? Type::factory()->create(['type_id' => $realType['type'], 'group_id' => $realType['group'], 'name' => $realType['type_name'], 'published' => true]);

    return Asset::factory()->withName()->create(array_merge([
        'assetable_id' => $character->character_id,
        'assetable_type' => CharacterInfo::class,
        'location_id' => $locationId,
        'root_location_id' => $rootLocationId,
        'location_flag' => 'Hangar',
        'type_id' => $type->type_id,
    ], $overrides));
}

/**
 * Seed a three-level nesting rooted in a station location:
 * capital ship → freighter → container → cargo (each child.location_id = parent.item_id).
 * Returns [location, capital, freighter, container, cargo].
 *
 * @return array<string, mixed>
 */
function makeNestedAssetChain(CharacterInfo $character): array
{
    $location = Location::factory()->for(Station::factory(), 'locatable')->create();
    $root = $location->location_id;

    $capital = makeCharacterAsset($character, $root, $root);
    $freighter = makeCharacterAsset($character, $capital->item_id, $root, ['location_flag' => 'ShipHangar']);
    $container = makeCharacterAsset($character, $freighter->item_id, $root, ['location_flag' => 'Cargo']);
    $cargo = makeCharacterAsset($character, $container->item_id, $root, ['location_flag' => 'Cargo']);

    return compact('location', 'capital', 'freighter', 'container', 'cargo');
}

/** Shows $tab of the inspection tabs, which are a select on a phone. */
function openInspectionTab($page, string $device, string $tab): void
{
    $device === 'iphone' ? $page->select('#tabs', $tab) : $page->click('[data-tab="'.$tab.'"]');
}

/** Creates one journal entry per ref_type, the first one is the newest. */
function makeJournalEntries(CharacterInfo $character, string ...$refTypes): void
{
    foreach ($refTypes as $index => $refType) {
        WalletJournal::factory()->create([
            'wallet_journable_id' => $character->character_id,
            'wallet_journable_type' => CharacterInfo::class,
            'date' => now()->subHours($index * 6),
            'ref_type' => $refType,
        ]);
    }
}

/** Waits until the journal of each character has the given number of rows and the filter is ready. */
function waitForJournalRows($page, array $rowsByCharacterId): void
{
    foreach ($rowsByCharacterId as $characterId => $rows) {
        waitUntil($page, "document.querySelectorAll('#journal-body-{$characterId} > li').length === {$rows}", 4000);
    }

    waitUntil($page, "document.getElementById('wallet-ref-type-filter').disabled === false", 4000);
}

/** Scrolls down and up in turn, because a location loads its items only once it is in view. */
function assertAssetsScript($page, string $condition): void
{
    $page->assertScript("(((list) => list?.scrollTo(0, list.scrollTop > 0 ? 0 : 1e6))(document.getElementById('assets-body')?.closest('.overflow-y-auto')), {$condition})");
}

/** Wait (with scroll) for a single asset/item name to appear on the assets list. */
function assetTextVisible($page, string $text): void
{
    assertAssetsScript($page, "document.body.innerText.includes('".addslashes($text)."')");
}

/** A container in a container and a contract with an item, for the inspection tabs. */
function makeInspectableDetails(CharacterInfo $character, int $locationId): void
{
    $outer = makeCharacterAsset($character, $locationId, $locationId, ['name' => 'Outer Container']);
    $inner = makeCharacterAsset($character, $outer->item_id, $locationId, ['name' => 'Inner Container']);
    makeCharacterAsset($character, $inner->item_id, $locationId, ['name' => 'Hidden Treasure']);

    ContractItem::factory()->create([
        'contract_id' => makeCharacterContracts($character, 1)->first()->contract_id,
        'type_id' => Type::factory()->state(['group_id' => Group::factory(), 'name' => 'Contract Item']),
        'is_included' => true,
    ]);
}

/** Opens what makeInspectableDetails() creates on the inspection page at $url. */
function assertInspectableDetailsOpen(string $device, string $url, string $screenshot): void
{
    $openTab = function (string $tab) use ($device, $url) {
        $page = deviceVisit($device, $url);
        $page->waitForText('Jane');
        $device === 'iphone' ? $page->select('#tabs', $tab) : $page->click('[data-tab="'.$tab.'"]');

        return $page;
    };

    $page = $openTab('Assets');
    assetTextVisible($page, 'Outer Container');
    $page->script("document.querySelector('#assets-body li button').click()");
    $page->waitForText('Inner Container');
    $page->script("document.querySelector('[role=dialog] [data-test=asset-contents]').click()");
    $page->waitForText('Hidden Treasure');
    $page->assertScript("[...document.querySelectorAll('[role=dialog] .shadow-xl')].every((dialog) => getComputedStyle(dialog).opacity === '1')");
    snap($page, "{$screenshot}-container-{$device}");
    $page->assertNoSmoke();

    $page = $openTab('Contracts');
    $page->assertScript("document.querySelector('[id^=contracts-body-] button') !== null");
    $page->script("document.querySelector('[id^=contracts-body-] button').click()");
    $page->waitForText('Contract Item');
    $page->assertScript("getComputedStyle(document.querySelector('[role=dialog] .shadow-xl')).opacity === '1'");
    snap($page, "{$screenshot}-contract-{$device}");
    $page->assertNoSmoke();
}
