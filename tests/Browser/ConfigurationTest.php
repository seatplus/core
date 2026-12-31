<?php

use Illuminate\Bus\UniqueLock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Seatplus\Auth\Jobs\RoleMemberSync;
use Seatplus\Auth\Models\CharacterUser;
use Seatplus\Auth\Models\User;
use Seatplus\Eveapi\Jobs\Seatplus\SdeImportJob;
use Seatplus\Eveapi\Jobs\Seatplus\UpdateCharacter;
use Seatplus\Eveapi\Models\BatchStatistic;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;
use Seatplus\Eveapi\Models\Schedules;
use Seatplus\Eveapi\Models\SsoScopes;
use Seatplus\Eveapi\Models\Universe\Location;
use Seatplus\Eveapi\Services\Sde\SdeClient;
use Seatplus\Eveapi\Services\Sde\SdeImportState;
use Seatplus\Eveapi\Services\Sde\SdeRelease;
use Seatplus\Web\Models\ManualLocation;
use Seatplus\Web\Services\QueueStatsService;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

const LONG_BALANCING = 'Balancing with a description that is much too long for a legend';

/** The configuration of the workers as BatchStatistic stores it. */
function workerConfiguration(int $processes): string
{
    return json_encode(['connection' => 'redis', 'queue' => ['high', 'medium', 'low', 'default'], 'balance' => false, 'processes' => $processes, 'timeout' => 120]);
}

/** Creates three finished updates for each configuration, 10, 20, 30 and 40 minutes long. */
function makeFinishedUpdates(): void
{
    $durations = ['Short' => 10, LONG_BALANCING => 20, workerConfiguration(7) => 30, workerConfiguration(12) => 40];

    foreach ($durations as $configuration => $minutes) {
        foreach (range(1, 3) as $day) {
            BatchStatistic::factory()->create([
                'queue_balancing_configuration' => $configuration,
                'started_at' => now()->startOfDay()->subDays($day),
                'finished_at' => now()->startOfDay()->subDays($day)->addMinutes($minutes),
            ]);
        }
    }
}

/** Creates what the settings pages show and returns the path of $view. */
function settingsPath(string $view, CharacterInfo $character): string
{
    SsoScopes::query()->create([
        'morphable_id' => $character->corporation_id,
        'morphable_type' => CorporationInfo::class,
        'type' => 'default',
        'selected_scopes' => ['esi-assets.read_assets.v1', 'esi-universe.read_structures.v1'],
    ]);
    SsoScopes::query()->create(['type' => 'global', 'selected_scopes' => ['esi-skills.read_skills.v1']]);
    makeFinishedUpdates();

    return match ($view) {
        'schedules-details' => route('schedules.details', Schedules::query()->firstOrFail()->id, false),
        'sso-edit' => route('view.scopes.settings', $character->corporation_id, false),
        'sso-global' => route('view.global.scopes', absolute: false),
        'users' => route('server.settings', absolute: false),
        'schedules' => route('schedules.index', absolute: false),
        'schedules-create' => route('schedules.create', absolute: false),
        'sso-overview' => route('settings.scopes', absolute: false),
        'performance' => route('performance.index', absolute: false),
        'user-settings' => route('user.settings', absolute: false),
    };
}

/** A JS expression for the value that a statistic with $label shows. */
function statisticValue(string $label): string
{
    return "[...document.querySelectorAll('main dt')].find((term) => term.textContent.trim() === '{$label}')?.parentElement.querySelector('dd')";
}

/** A JS expression for the colour of the text $text in the value of $label. */
function statisticColor(string $label, string $text): string
{
    $value = statisticValue($label);

    return "getComputedStyle([{$value}, ...{$value}.querySelectorAll('*')].findLast((element) => element.textContent.trim() === '{$text}')).color";
}

/** @return list<string> the names of the switches that are on */
function selectedScopeSwitches(mixed $page): array
{
    return $page->script("[...document.querySelectorAll('main [role=switch][aria-checked=true]')].map((element) => ".accessibleName('element').').sort()');
}

/** Records every text and point that a chart draws from now on. */
function recordCanvas(mixed $page): void
{
    $page->script(<<<'JS'
        (() => {
            const { fillText, arc } = CanvasRenderingContext2D.prototype;
            window.drawnTexts = [];
            window.drawnPoints = [];
            CanvasRenderingContext2D.prototype.fillText = function (text, ...rest) {
                window.drawnTexts.push([text, this.fillStyle]);
                return fillText.call(this, text, ...rest);
            };
            CanvasRenderingContext2D.prototype.arc = function (x, y, ...rest) {
                window.drawnPoints.push([x, y]);
                return arc.call(this, x, y, ...rest);
            };
        })()
        JS);
}

/** Gives $user a suggestion for the name of the unknown location $locationId. */
function suggestLocation(int $locationId, string $name, User $user, bool $isSelected = false): ManualLocation
{
    return ManualLocation::factory()->create([
        'location_id' => $locationId,
        'name' => $name,
        'user_id' => $user->id,
        'selected' => $isSelected,
    ]);
}

it('shows every settings page with its own title and in both themes', function (string $device, string $view, string $heading, string $title, string $text) {
    $character = actingAsSuperuser();

    $page = deviceVisit($device, settingsPath($view, $character));
    $page->waitForText($text);
    $page->waitForEvent('networkidle');

    expect(firstLevelHeadings($page))->toBe([$heading])
        ->and($page->script('document.title'))->toBe("{$title} - Seatplus")
        ->and(sidewaysOverflow($page))->toBe([0, 0]);

    snap($page, "configuration-{$view}-{$device}");
    $page->assertNoJavaScriptErrors();
})->with(['desktop', 'iphone'])->with([
    'users' => ['users', 'Server Settings', 'Users', 'Impersonate'],
    'schedules' => ['schedules', 'Server Settings', 'Schedules Settings', 'Create schedule'],
    'schedules create' => ['schedules-create', 'Create Schedule', 'Create Schedule', 'Save'],
    'schedules details' => ['schedules-details', 'Edit Schedule', 'Edit Schedule', 'Delete'],
    'sso overview' => ['sso-overview', 'Server Settings', 'SSO Settings', 'Create SSO setting'],
    'sso edit' => ['sso-edit', 'Edit Scope Settings', 'Edit Scope Settings', 'Corporation Scopes'],
    'performance' => ['performance', 'Server Performance', 'Server Performance', 'Server Performance'],
    'user settings' => ['user-settings', 'User Settings', 'User Settings', 'Logout'],
]);

it('leads from a page of one setting back to its list', function (string $view, string $text, string $listRoute) {
    $character = actingAsSuperuser();

    $page = visit(settingsPath($view, $character));
    $page->waitForText($text);

    expect($page->script("[...document.querySelectorAll('nav[aria-label=Breadcrumb] a')].filter((link) => link.checkVisibility()).map((link) => new URL(link.href).pathname)"))
        ->toBe([route($listRoute, absolute: false)]);
})->with([
    'schedules create' => ['schedules-create', 'Save', 'schedules.index'],
    'schedules details' => ['schedules-details', 'Save', 'schedules.index'],
    'sso edit' => ['sso-edit', 'Corporation Scopes', 'settings.scopes'],
]);

it('switches the settings with links that tell which one is open', function () {
    actingAsSuperuser();
    $tab = fn (string $name): string => "[...document.querySelectorAll('nav[aria-label=Settings] a')].find((link) => link.textContent.trim() === '{$name}')";
    $currentTabs = "[...document.querySelectorAll('nav[aria-label=Settings] [aria-current=page]')].map((link) => link.textContent.trim()).join()";

    $page = visit(route('server.settings', absolute: false));
    $page->waitForText('Available Settings');
    $page->assertScript("[...document.querySelectorAll('main h2')].some((heading) => heading.textContent.trim() === 'Available Settings')");
    $page->assertScript($currentTabs, 'User List');

    foreach (['Schedules' => 'schedules.index', 'SSO Setting' => 'settings.scopes'] as $name => $route) {
        tabToWithVisibleFocus($page, $tab($name));
        pressOnFocused($page, 'Enter');
        waitUntil($page, 'location.pathname === '.json_encode(route($route, absolute: false)));
        waitUntil($page, "{$currentTabs} === '{$name}'", 3000);
    }
});

it('switches the settings on a phone with a select that has a name', function () {
    actingAsSuperuser();
    $select = "[...document.querySelectorAll('main select')].find((element) => element.checkVisibility())";

    $page = deviceVisit('iphone', route('server.settings', absolute: false));
    $page->waitForText('Available Settings');
    $page->assertScript(accessibleName($select)." !== ''");
    $page->script("{$select}.dataset.test = 'settings-select'");

    $page->select('@settings-select', 'Schedules');
    waitUntil($page, 'location.pathname === '.json_encode(route('schedules.index', absolute: false)));
    waitUntil($page, "{$select}?.selectedOptions[0].textContent.trim() === 'Schedules'", 3000);
});

it('shows a dash until the worker stats arrive and marks errors', function (int $errors) {
    actingAsSuperuser();
    test()->mock(QueueStatsService::class)->shouldReceive('get')->andReturn(['queue_count' => 3, 'error_count' => $errors, 'status' => 'running']);
    $values = '['.implode(', ', array_map(fn (string $label): string => statisticValue($label).'?.textContent.trim()', ['Worker load', 'Error count', 'Status'])).']';

    $page = visit(route('server.settings', absolute: false));
    waitUntil($page, "{$values}[0] === '3'");
    holdRequests($page, 'queueStats');
    $page->script("[...document.querySelectorAll('main nav a')].find((link) => link.textContent.trim() === 'Schedules').click()");
    waitUntil($page, 'location.pathname === '.json_encode(route('schedules.index', absolute: false)).' && window.heldRequests.size > 0');

    expect($page->script($values))->toBe(['–', '–', '–'])
        ->and($page->script("[...document.querySelectorAll('main a[href$=\"/horizon\"]')].map((link) => link.textContent.trim())"))->toBe(['Open Horizon']);

    releaseRequests($page);

    waitUntil($page, "{$values}.join().toLowerCase() === '3,{$errors},running'", 3000);
    $page->assertScript('('.statisticColor('Error count', (string) $errors).' !== '.statisticColor('Worker load', '3').') === '.json_encode($errors > 0));
})->with(['errors' => 2, 'no errors' => 0]);

it('lists the other characters of a user once', function () {
    actingAsSuperuser();
    $user = makeOnboardedUser('Jane Main');
    foreach (['Jane Alt', 'Jane Hauler'] as $name) {
        CharacterUser::create([
            'user_id' => $user->id,
            'character_id' => CharacterInfo::factory()->create(['name' => $name])->character_id,
            'character_owner_hash' => sha1($name),
        ]);
    }
    makeOnboardedUser('Solo Pilot');
    $row = fn (string $name): string => "[...document.querySelectorAll('main li')].find((item) => item.textContent.includes('{$name}') && item.querySelector('button'))";

    $page = visit(route('server.settings', absolute: false));
    $page->waitForText('Solo Pilot');

    $also = $page->script("[...{$row('Jane Main')}.querySelectorAll('*')].map((element) => element.textContent.trim().replace(/\\s+/g, ' ')).findLast((text) => text.startsWith('Also:'))");
    expect(['Also: Jane Alt, Jane Hauler', 'Also: Jane Hauler, Jane Alt'])->toContain($also)
        ->and($page->script("{$row('Jane Main')}.textContent.split('Jane Alt').length - 1"))->toBe(1)
        ->and($page->script("{$row('Solo Pilot')}.textContent.includes('Also')"))->toBeFalse();

    $search = "document.getElementById('search_field')";
    tabToWithVisibleFocusIn($page, $search, "{$search}.parentElement");
    $page->type('#search_field', 'Solo');
    waitUntil($page, "! {$row('Jane Main')} && !! {$row('Solo Pilot')}");
});

it('shows schedules with readable names', function () {
    actingAsSuperuser();
    Schedules::query()->delete();
    Schedules::query()->create(['job' => UpdateCharacter::class, 'expression' => '0 * * * *']);
    Schedules::query()->create(['job' => RoleMemberSync::class, 'expression' => '7 7 * * *']);
    $row = fn (string $name): string => "[...document.querySelectorAll('main li')].find((item) => item.textContent.includes('{$name}'))";

    $page = visit(route('schedules.index', absolute: false));
    $page->waitForText('Update Character');

    $page->assertDontSee('Update Character.');
    $page->assertDontSee('Seatplus\\');
    $page->assertScript("{$row('Update Character')}.querySelector('[title]')?.title", UpdateCharacter::class);
    $page->assertScript("{$row('Update Character')}.textContent.includes('every hour')");
    $page->assertScript("{$row('Role Member Sync')}.textContent.includes('7 7 * * *')");

    $page->script("{$row('Update Character')}.querySelector('a').click()");
    $page->waitForText('Schedule');
    waitUntil($page, "document.getElementById('expression')?.selectedOptions[0]?.textContent.trim() === 'every hour'", 3000);
    $page->assertSee('Update Character');
    $page->assertScript("!! document.querySelector('main [title=".json_encode(addslashes(UpdateCharacter::class))."]')");
});

it('creates a schedule once both fields are chosen and shows a refusal', function () {
    actingAsSuperuser();
    Schedules::query()->delete();
    $save = buttonLabelled('Save');

    $page = visit(route('schedules.create', absolute: false));
    $page->waitForText('Save');
    $page->assertScript("{$save}?.disabled");
    $page->assertScript(accessibleName("document.getElementById('expression')"), 'Schedule');
    $page->assertScript("[...document.getElementById('job').options].some((option) => option.textContent.trim() === 'Role Member Sync')");

    $page->select('#job', UpdateCharacter::class);
    $page->assertScript("{$save}.disabled");
    $page->select('#expression', '0 * * * *');
    waitUntil($page, "! {$save}.disabled", 3000);

    rewriteNextRequest($page, '"expression":"0 * * * *"', '"expression":""');
    $page->click('button:has-text("Save")');
    waitUntil($page, "document.getElementById('expression-error')?.textContent.trim() === 'The expression field is required.'");

    holdRequests($page, 'configuration/schedules');
    $page->click('button:has-text("Save")');
    waitUntil($page, 'window.heldRequests.size === 1');
    $page->assertScript("{$save}.disabled");
    releaseRequests($page);
    waitUntil($page, 'location.pathname === '.json_encode(route('schedules.index', absolute: false)));

    expect(Schedules::query()->sole()->only('job', 'expression'))->toBe(['job' => UpdateCharacter::class, 'expression' => '0 * * * *']);
});

it('keeps the focus on a scope that is toggled with the keyboard', function () {
    $character = actingAsSuperuser();
    $corporationSwitch = fn (string $name): string => scopeSwitch('Corporation Scopes', $name);

    $page = visit(settingsPath('sso-global', $character));
    $page->waitForText('Corporation Scopes');
    $page->assertSee('Global SSO Scopes');
    $page->assertScript("!! {$corporationSwitch('Assets')}");
    expect(selectedScopeSwitches($page))->toBe([]);

    foreach (['Assets', 'Wallet'] as $name) {
        tabTo($page, $corporationSwitch($name));
        pressOnFocused($page, 'Space');
        waitUntil($page, "{$corporationSwitch($name)}.getAttribute('aria-checked') === 'true'", 3000);
        $page->assertScript("document.activeElement === {$corporationSwitch($name)}");
    }
    // Every corporation scope needs the roles of the character.
    expect(selectedScopeSwitches($page))->toBe(['Assets', 'Roles', 'Wallet']);

    $page->script("{$corporationSwitch('Assets')}.focus()");
    pressOnFocused($page, 'Space');
    waitUntil($page, "{$corporationSwitch('Assets')}.getAttribute('aria-checked') === 'false'", 3000);
    $page->assertScript("document.activeElement === {$corporationSwitch('Assets')}");
    // Assets and wallet share the scope for the divisions.
    expect(selectedScopeSwitches($page))->toBe(['Roles', 'Wallet']);

    $page->click('button:has-text("Save")');
    waitUntil($page, 'location.pathname === '.json_encode(route('settings.scopes', absolute: false)));

    expect(SsoScopes::query()->whereNull('morphable_id')->sole()->selected_scopes)->toEqualCanonicalizing([
        'esi-skills.read_skills.v1',
        'esi-wallet.read_corporation_wallets.v1',
        'esi-corporations.read_divisions.v1',
        'esi-characters.read_corporation_roles.v1',
    ]);
});

it('deletes an SSO setting and says what a new one needs', function () {
    $character = actingAsSuperuser();

    $page = visit(settingsPath('sso-edit', $character));
    $page->waitForText('Corporation Scopes');
    $page->assertScript('!! '.buttonLabelled('Delete'));
    $page->click('button:has-text("Delete")');
    waitUntil($page, 'location.pathname === '.json_encode(route('settings.scopes', absolute: false)));
    expect(SsoScopes::query()->where('morphable_id', $character->corporation_id)->exists())->toBeFalse();

    $page->script("[...document.querySelectorAll('main a')].find((link) => link.textContent.trim() === 'Create SSO setting').click()");
    $page->waitForText('Create Scope Settings');
    // The toast may still cover the button.
    $page->script(buttonLabelled('Save').'.click()');
    $page->waitForText('At least one corporation or alliance is required to be selected');
    $page->assertNoJavaScriptErrors();
});

it('reviews suggestions for locations', function (string $device) {
    $character = actingAsSuperuser();
    $user = userOfCharacter($character->character_id);
    $character->forceFill(['name' => 'Main Pilot'])->save();
    attachOwnedCharacter($character)->forceFill(['name' => 'Alt Pilot'])->save();
    $userWithoutMain = new User;
    $userWithoutMain->save();

    suggestLocation(9001, 'Chosen Keepstar', $user, isSelected: true);
    $astrahus = suggestLocation(9002, 'Open Astrahus', makeOnboardedUser('Solo Pilot'));
    suggestLocation(9002, 'Other Astrahus', $user);
    suggestLocation(9003, 'Open Raitaru', $userWithoutMain);

    $page = deviceVisit($device, route('manage.manual_locations', absolute: false));
    $page->waitForText('Chosen Keepstar');

    $options = $page->script("[...document.querySelectorAll('main [role=radio]')].map((option) => option.innerText.replace(/\\s+/g, ' ').trim())");
    expect($options)->toHaveCount(4)
        ->and($options[0])->toStartWith('Open Astrahus Submitted by Solo Pilot')->not->toContain('(')
        ->and($options[1])->toStartWith('Other Astrahus Submitted by Main Pilot (Alt Pilot)')
        ->and($options[2])->toStartWith('Open Raitaru Submitted by an unknown user')->not->toContain('(')
        ->and($options[3])->toStartWith('Chosen Keepstar')
        ->and($page->script("document.querySelector('main').innerText.includes('? - ')"))->toBeFalse()
        ->and($page->script("[...document.querySelectorAll('main [role=radiogroup]')].filter((group) => ".accessibleName('group').".startsWith('Options')).length"))->toBe(0);
    $page->assertSee('This location could not be resolved via ESI. Choose the suggestion that fits best.');
    expect(sidewaysOverflow($page))->toBe([0, 0]);

    $disabled = "[...document.querySelectorAll('main button')].filter((button) => button.textContent.trim() === 'Save').map((button) => button.disabled)";
    expect($page->script($disabled))->toBe([true, true, false]);
    $page->click('Open Astrahus');
    waitUntil($page, "{$disabled}.join() === 'false,true,false'", 3000);
    snap($page, "manual-locations-review-{$device}");

    $page->script(buttonLabelled('Save').'.click()');
    waitUntil($page, "! document.querySelector('main').innerText.includes('Other Astrahus')");
    $page->assertNoJavaScriptErrors();
    expect($astrahus->refresh()->selected)->toBeTruthy();
})->with(['desktop', 'iphone']);

it('says that there is nothing to review or to measure', function () {
    actingAsSuperuser();

    $page = visit(route('manage.manual_locations', absolute: false));
    $page->waitForText('No suggestions to review.');

    $page->navigate(route('performance.index', absolute: false));
    $page->waitForText('No finished updates yet.');
    $page->assertNotPresent('main canvas');
});

it('draws the performance chart in the colours of the theme and cuts only long labels', function () {
    actingAsSuperuser();
    makeFinishedUpdates();

    $page = visit(route('performance.index', absolute: false));
    waitUntil($page, "document.querySelector('main canvas')?.width > 0", 4000);
    recordCanvas($page);

    // The chart draws again when its size changes.
    $page->script("document.querySelector('main canvas').parentElement.style.width = '600px'");
    waitUntil($page, 'window.drawnPoints.length > 0', 3000);
    $page->script(<<<'JS'
        (async () => {
            const canvas = document.querySelector('main canvas');
            const frame = () => new Promise((resolve) => requestAnimationFrame(resolve));
            for (const [x, y] of [...window.drawnPoints]) {
                const { left, top } = canvas.getBoundingClientRect();
                canvas.dispatchEvent(new MouseEvent('mousemove', { clientX: left + x, clientY: top + y, bubbles: true }));
                await frame();
                await frame();
            }
            canvas.dispatchEvent(new MouseEvent('mouseout'));
            await frame();
        })()
        JS);
    $tooltips = $page->script("[...new Set(window.drawnTexts.map(([text]) => text).filter((text) => /: \d+ minutes$/.test(text)))]");
    $cut = array_values(array_filter($tooltips, fn (string $text): bool => str_starts_with($text, 'Balancing')));
    expect($tooltips)->toContain('Short: 10 minutes', '7 processes: 30 minutes', '12 processes: 40 minutes')
        ->and($cut)->toHaveCount(1)
        ->and($cut[0])->toMatch('/(\.\.\.|…): 20 minutes$/')
        ->and(strlen($cut[0]))->toBeLessThan(strlen(LONG_BALANCING));

    $page->script("(() => { window.drawnTexts = []; document.documentElement.classList.add('dark'); })()");
    waitUntil($page, 'window.drawnTexts.length > 0', 3000);
    $wrongColors = $page->script(<<<'JS'
        (() => {
            const context = document.createElement('canvas').getContext('2d');
            const colors = ['--content', '--content-secondary', '--content-muted'].map((token) => {
                context.fillStyle = getComputedStyle(document.documentElement).getPropertyValue(token);
                return context.fillStyle;
            });

            return window.drawnTexts.filter(([, color]) => ! colors.includes(color));
        })()
        JS);
    expect($wrongColors)->toBe([]);
});

it('shows the user settings with one heading and a plain logout button', function () {
    actingAsCharacter();

    $page = visit(route('user.settings', absolute: false));
    $page->waitForText('Main Character');

    expect($page->script("[...document.querySelectorAll('h1, h2, h3')].filter((heading) => heading.textContent.trim() === 'User Settings').length"))->toBe(1)
        ->and($page->script(accessibleName("document.querySelector('main select')")))->toBe('Language')
        ->and($page->script(buttonLabelled('Logout').".getBoundingClientRect().width < document.querySelector('main').clientWidth / 3"))->toBeTrue();

    $page->click('Logout');
    waitUntil($page, "location.pathname === '/login'");
});

/** Ends the queued import the way the queue does. */
function endStaticDataImport(): void
{
    Cache::lock(UniqueLock::getKey(new SdeImportJob))->forceRelease();
}

function staticDataRelease(string $version): SdeRelease
{
    return new SdeRelease('20261228T110000Z', '2026-12-28T11:00:00Z', ['types' => ['version' => $version, 'url' => 'https://example.com']]);
}

const STATIC_DATA_BUTTON = "document.querySelector('section[aria-labelledby=static-data-heading] button')";

it('imports the static data from the settings', function (string $device) {
    Queue::fake();
    actingAsSuperuser();
    $state = resolve(SdeImportState::class);
    test()->mock(SdeClient::class)->shouldReceive('latestRelease')->andReturn(staticDataRelease('2'));
    $isImporting = STATIC_DATA_BUTTON.'.disabled && '.STATIC_DATA_BUTTON.".textContent.trim() === 'Importing…'";
    $isIdle = '! '.STATIC_DATA_BUTTON.'.disabled';

    $page = deviceVisit($device, route('schedules.index', absolute: false));
    $page->waitForText('Not imported yet');
    $page->click('Import now');
    waitUntil($page, $isImporting);
    Queue::assertPushed(SdeImportJob::class, 1);

    // A reload keeps the running import.
    $page->navigate(route('schedules.index', absolute: false));
    waitUntil($page, $isImporting);

    $state->recordFailure('CCP is down');
    endStaticDataImport();
    $page->waitForText('CCP is down');
    waitUntil($page, $isIdle);

    // Another import ends while the page is open, and its time must not count as the end of the next one.
    $state->recordImport(staticDataRelease('1'));
    $page->click('Import now');
    $page->waitForText('New static data available');
    $page->assertDontSee('CCP is down');
    waitUntil($page, $isImporting);
    snap($page, "configuration-static-data-new-{$device}");

    test()->travel(1)->minutes();
    holdRequests($page, 'has_new_static_data');
    $state->recordImport(staticDataRelease('2'));
    endStaticDataImport();
    waitUntil($page, 'window.heldRequests.size > 0');
    $page->assertDontSee('New static data available');
    releaseRequests($page);
    $page->waitForText('Up to date');
    waitUntil($page, $isIdle);

    expect(sidewaysOverflow($page))->toBe([0, 0]);
    $page->assertNoJavaScriptErrors();
})->with(['desktop', 'iphone']);

it('stops waiting for an import that a cleared cache removed', function () {
    Queue::fake();
    actingAsSuperuser();
    SdeImportJob::dispatch();

    $page = visit(route('schedules.index', absolute: false));
    waitUntil($page, STATIC_DATA_BUTTON.'.disabled');
    endStaticDataImport();
    waitUntil($page, '! '.STATIC_DATA_BUTTON.'.disabled');
    $page->assertSee('Not imported yet');
});

it('keeps the age of the static data when CCP is unreachable', function () {
    actingAsSuperuser();
    resolve(SdeImportState::class)->recordImport(new SdeRelease('20261228T110000Z', '2026-12-28T11:00:00Z', []));
    test()->mock(SdeClient::class)->shouldReceive('latestRelease')->andThrow(new RuntimeException('unreachable'));

    visit(route('schedules.index', absolute: false))
        ->waitForText('Could not check for a new version')
        ->assertSee('release of 28 Dec 2026');
});
