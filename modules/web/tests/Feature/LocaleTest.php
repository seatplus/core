<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Seatplus\Web\Http\Middleware\HandleInertiaRequests;
use Seatplus\Web\Http\Middleware\SetLocale;
use Seatplus\Web\Support\Locales;
use Seatplus\Web\Support\Translations;
use Symfony\Component\HttpFoundation\Response;

/**
 * Run the SetLocale middleware for a synthetic request and return the resulting app locale.
 */
function localeFor(array $server = [], ?string $sessionLocale = null): string
{
    app()->setLocale(config('app.locale'));

    $request = Request::create('/', 'GET', server: $server);

    $session = resolve('session')->driver();
    if ($sessionLocale !== null) {
        $session->put('locale', $sessionLocale);
    }
    $request->setLaravelSession($session);
    app()->instance('request', $request);

    (new SetLocale)->handle($request, fn () => new Response);

    return app()->getLocale();
}

/**
 * @param  array<string, string>  $files
 */
function withTranslationFiles(array $files, Closure $callback): void
{
    $dir = sys_get_temp_dir().'/i18n-'.uniqid();

    foreach ($files as $name => $content) {
        File::ensureDirectoryExists(dirname("{$dir}/{$name}"));
        File::put("{$dir}/{$name}", $content);
    }

    try {
        $callback($dir);
    } finally {
        File::deleteDirectory($dir);
    }
}

function inertiaVersion(): string
{
    return (string) resolve(HandleInertiaRequests::class)->version(request());
}

/*
 * SetLocale middleware — resolution chain (browser + session tiers, no column needed).
 */

test('resolves the locale from the browser Accept-Language header', function () {
    expect(localeFor(['HTTP_ACCEPT_LANGUAGE' => 'de']))->toBe('de');
});

test('ignores an unsupported browser locale and uses the app default', function () {
    expect(localeFor(['HTTP_ACCEPT_LANGUAGE' => 'fr']))->toBe('en');
});

test('defaults to the app locale with no signal', function () {
    expect(localeFor())->toBe('en');
});

test('available locales are derived from the lang directories', function () {
    expect(Locales::available())->toContain('en')->toContain('de');
});

test('available locales include locales from other package namespaces', function () {
    // A plugin (e.g. notifications) shipping only French under its own namespace.
    $dir = sys_get_temp_dir().'/i18n-'.uniqid();
    mkdir($dir.'/fr', 0777, true);
    resolve('translator')->addNamespace('discord', $dir);

    $available = Locales::available();

    rmdir($dir.'/fr');
    rmdir($dir);

    expect($available)->toContain('fr');
});

test('the session pick beats the browser language', function () {
    expect(localeFor(['HTTP_ACCEPT_LANGUAGE' => 'de'], sessionLocale: 'en'))->toBe('en');
});

/*
 * Translations::gather — the prop builder (structure + fallback).
 */

test('gather returns the namespaced structure for a locale', function () {
    $bag = Translations::gather(['web::auth'], 'de');

    expect($bag)->toHaveKey('web::')
        ->and($bag['web::']['auth']['login_welcome'])
        ->toBe('Willkommen, bitte melde dich über EVE Online SSO an');
});

test('gather falls back to the fallback locale for untranslated groups', function () {
    withTranslationFiles(['en/market.php' => "<?php return ['bounty_prize' => 'Bounty Prize'];"], function (string $dir) {
        Lang::addNamespace('discord', $dir);

        expect(Translations::gather(['discord::market'], 'de'))
            ->toBe(['discord::' => ['market' => ['bounty_prize' => 'Bounty Prize']]]);
    });
});

test('gather falls back per nested key', function () {
    $files = [
        'en/market.php' => "<?php return ['status' => ['open' => 'Open', 'closed' => 'Closed']];",
        'de/market.php' => "<?php return ['status' => ['open' => 'Offen']];",
    ];

    withTranslationFiles($files, function (string $dir) {
        Lang::addNamespace('discord', $dir);

        expect(Translations::gather(['discord::market'], 'de')['discord::']['market']['status'])
            ->toBe(['open' => 'Offen', 'closed' => 'Closed']);
    });
});

/*
 * JSON translations — the English text is the key.
 */

test('PHP translates a text with the JSON file', function () {
    app()->setLocale('de');

    expect(__('Language'))->toBe('Sprache')
        ->and(__('Not translated.'))->toBe('Not translated.');
});

test('a guest gets the JSON texts of the current locale', function () {
    $this->withSession(['locale' => 'de'])->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->where('jsonTranslations.Language', 'Sprache'));
});

test('a locale without JSON texts gets an object', function () {
    withTranslationFiles(['fr/market.php' => '<?php return [];'], function (string $dir) {
        Lang::addNamespace('discord', $dir);

        $this->withSession(['locale' => 'fr'])
            ->get(route('login'), ['X-Inertia' => 'true', 'X-Inertia-Version' => inertiaVersion()])
            ->assertOk()
            ->assertSee('"jsonTranslations":{}', false);
    });
});

test('the JSON texts are sent once per locale', function (string $locale, string $loaded, bool $isSent) {
    $response = $this->withSession(['locale' => $locale])->get(route('login'), [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => inertiaVersion(),
        'X-Inertia-Except-Once-Props' => $loaded,
    ])->assertOk();

    expect($response->json('props'))->toHaveKey('locale', $locale)
        ->and(array_key_exists('jsonTranslations', $response->json('props')))->toBe($isSent)
        ->and($response->json('onceProps'))->toHaveKey("jsonTranslations:{$locale}");
})->with([
    'loaded' => ['de', 'jsonTranslations:de', false],
    'other language loaded' => ['de', 'jsonTranslations:en', true],
    'back to English' => ['en', 'jsonTranslations:de', true],
]);

test('the error page has the JSON texts', function () {
    Route::middleware('web')->get('/gone', fn () => abort(404));

    $this->withSession(['locale' => 'de'])->get('/gone')
        ->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page->component('Error')->where('jsonTranslations.Language', 'Sprache'));
});

test('the JSON file of a plugin adds texts and a locale', function () {
    withTranslationFiles(['de.json' => '{"Fleet": "Flotte"}', 'fr.json' => '{"Fleet": "Flotte française"}'], function (string $dir) {
        Lang::addJsonPath($dir);

        expect(Locales::available())->toContain('de', 'en', 'fr')
            ->and(Translations::json('de'))->toMatchArray(['Fleet' => 'Flotte', 'Language' => 'Sprache'])
            ->and(Translations::json('fr'))->toBe(['Fleet' => 'Flotte française']);
    });
});

test('a page declares its own translation groups as a pageTranslations prop', function () {
    $this->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->has('pageTranslations.web::.auth.login_welcome'));
});

/*
 * Switch route (LocaleController) — guest-allowed.
 */

test('a guest switch is stored in the session', function () {
    $this->post(route('locale.update'), ['locale' => 'de'])
        ->assertRedirect()
        ->assertSessionHas('locale', 'de');
});

test('an unsupported locale is rejected', function () {
    $this->post(route('locale.update'), ['locale' => 'klingon'])
        ->assertSessionHasErrors('locale');

    $this->assertNull(session('locale'));
});

test('the missing translation keys command runs', function () {
    $this->artisan('seatplus:i18n:missing-keys')->assertSuccessful();
});

/*
 * Account column tier — needs the released auth users.locale column (CI resolves auth 4.1.3;
 * a stale local web vendor pinned to 4.1.1 will fail these until updated).
 */

test('an authenticated choice persists to the account', function () {
    $this->actingAs($this->test_user)
        ->post(route('locale.update'), ['locale' => 'de'])
        ->assertRedirect();

    expect($this->test_user->refresh()->locale)->toBe('de');
});

test('the account locale wins over the browser language', function () {
    $this->test_user->update(['locale' => 'de']);
    $this->actingAs($this->test_user);

    expect(localeFor(['HTTP_ACCEPT_LANGUAGE' => 'en']))->toBe('de');
});
