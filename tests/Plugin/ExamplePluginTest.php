<?php

use Acme\ExamplePlugin\Jobs\LogGreeting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Pest\Browser\Playwright\Playwright;
use PHPUnit\Framework\ExpectationFailedException;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Web\Services\Plugins\InstalledPlugins;
use Seatplus\Web\Services\Plugins\Plugin;
use Seatplus\Web\Support\AccessControl\AssignablePermissions;

require_once __DIR__.'/../Browser/helpers.php';

uses(RefreshDatabase::class);

beforeEach(fn () => $this->browserTimeout = Playwright::timeout());
afterEach(fn () => Playwright::setTimeout($this->browserTimeout));

function actingAsPluginUser(): void
{
    userOfCharacter(actingAsCharacter()->character_id)->givePermissionTo(Permission::findOrCreate('view example plugin'));
}

it('renders the plugin page from the production build', function () {
    actingAsPluginUser();

    $page = visit('/example-plugin');
    $page->waitForText('Hello from the plugin');

    $page->assertSee('Example Plugin')
        ->assertNoJavaScriptErrors()
        // The default layout, the compiled Tailwind class and the sidebar link.
        ->assertScript("document.querySelector('nav a[href$=\"/example-plugin\"]') !== null")
        ->assertScript("getComputedStyle(document.querySelector('.p-\\\\[37px\\\\]')).padding", '37px');
});

it('shows the texts of the plugin in the language of the user', function () {
    actingAsPluginUser();

    $page = visit('/example-plugin');
    $page->waitForText('2 fleets');
    auth()->user()->update(['locale' => 'de']);

    $page->navigate('/example-plugin')
        ->assertSee('Hallo vom Plugin')
        ->assertSee('2 Flotten')
        ->assertNoJavaScriptErrors();
});

it('does not resolve a page outside the pages of the plugin', function (string $name, string $error) {
    Route::middleware('web')->get('/bad-page', fn () => Inertia::render($name, ['greeting' => 'Hello from the plugin']));
    actingAsPluginUser();

    $page = visit('/bad-page');
    $page->waitForEvent('networkidle');

    $page->assertDontSee('Hello from the plugin');

    // Pest retries a failing assertion until the timeout, and this one has to fail.
    Playwright::setTimeout(500);
    expect(fn () => $page->assertNoJavaScriptErrors())->toThrow(ExpectationFailedException::class, $error);
})->with([
    'parent directory' => ['acme/example-plugin::../Pages/Example/Index', 'Invalid page name'],
    'absolute path' => ['/vendor/acme/example-plugin/resources/js/Pages/Example/Index', 'Invalid page name'],
    'wrong case' => ['Acme/Example-Plugin::Example/Index', 'Invalid page name'],
    'unknown page' => ['acme/example-plugin::Example/Unknown', 'Page not found'],
    'package of another type' => ['acme/library::Index', 'Page not found'],
    'core page' => ['acme/example-plugin::Error', 'Page not found'],
]);

it('protects the page and the sidebar entry with the permission', function () {
    $character = actingAsCharacter();
    $routes = fn (): array => data_get($this->get('/home')->inertiaProps(), 'sidebar.*.entries.*.route');

    $this->get('/example-plugin')->assertForbidden();
    expect($routes())->toContain('home')->not->toContain('example-plugin.index');

    userOfCharacter($character->character_id)->givePermissionTo(Permission::findOrCreate('view example plugin'));
    auth()->user()->refresh();

    $this->get('/example-plugin')->assertInertia(fn ($page) => $page->component('acme/example-plugin::Example/Index'));
    expect($routes())->toContain('home', 'example-plugin.index');
});

it('offers its permission in the control groups before anyone granted it', function () {
    expect(DB::table('permissions')->where('name', 'view example plugin')->exists())->toBeFalse()
        ->and(AssignablePermissions::all())->toContain('view example plugin');
});

it('offers its job for the schedules without scheduling it', function () {
    actingAsSuperuser();

    $this->get(route('schedules.create'))->assertInertia(fn ($page) => $page->where('jobs', [...config('seatplus.updateJobs'), LogGreeting::class]));
    expect(DB::table('schedules')->where('job', LogGreeting::class)->exists())->toBeFalse();
});

it('reads the metadata through Composer', function () {
    expect(InstalledPlugins::all()->all())->toEqual([
        new Plugin('acme/example-plugin', '1.0.0', 'Example Plugin', 'https://example.com/docs', 'example-plugin:uninstall'),
    ]);

    $this->artisan('about', ['--only' => 'seatplus_plugins'])->expectsOutputToContain('Example Plugin 1.0.0');
});

it('removes its data with the uninstall command', function () {
    actingAsSuperuser();
    auth()->user()->givePermissionTo(Permission::findOrCreate('view example plugin'));
    $this->post(route('schedules.updateOrCreate'), ['job' => LogGreeting::class, 'expression' => '0 0 * * *']);
    $permission = DB::table('permissions')->where('name', 'view example plugin');
    $schedule = DB::table('schedules')->where('job', LogGreeting::class);
    $otherSchedules = DB::table('schedules')->where('job', '!=', LogGreeting::class)->count();

    expect($permission->exists())->toBeTrue()
        ->and($schedule->exists())->toBeTrue();
    $this->artisan(InstalledPlugins::all()->sole()->uninstallCommand)->assertSuccessful();
    expect($permission->exists())->toBeFalse()
        ->and($schedule->exists())->toBeFalse()
        ->and(DB::table('schedules')->count())->toBe($otherSchedules);
});
