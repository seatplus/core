<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Inertia\Testing\AssertableInertia as Assert;
use Seatplus\Auth\Models\User;
use Seatplus\Eveapi\Models\Universe\Category;
use Seatplus\Eveapi\Models\Universe\Group;
use Seatplus\Eveapi\Models\Universe\Location;
use Seatplus\Eveapi\Models\Universe\Station;
use Seatplus\Eveapi\Models\Universe\Type;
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

/**
 * @param  array<string, mixed>  $data
 */
function storedSession(array $data): string
{
    $session = resolve('session')->driver();
    $session->replace($data);
    $id = $session->getId();
    $session->getHandler()->write($id, serialize($data));

    // The next request has to read the stored data again.
    $session->flush();
    $session->setId(null);

    return $id;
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

test('the impersonation messages speak the language of the page they appear on', function (string $origin, string $target, string $started, string $stopped) {
    assignPermission($this->test_user, 'superuser');
    $this->test_user->update(['locale' => $origin]);
    $user = Event::fakeFor(fn () => User::factory()->create(['locale' => $target]));
    $name = $user->mainCharacter->name;

    $this->actingAs($this->test_user)
        ->post(route('impersonate.start', $user->id))
        ->assertSessionHas('success', "{$started} {$name}");

    $this->post(route('impersonate.stop'))->assertSessionHas('success', $stopped);
    $this->assertAuthenticatedAs($this->test_user);
})->with([
    'German to English' => ['de', 'en', 'Impersonating', 'Du bist wieder du selbst'],
    'English to German' => ['en', 'de', 'Angemeldet als', 'Impersonation stopped'],
]);

test('the message for an impersonated applicant speaks the language of the applicant', function () {
    assignPermission($this->test_user, 'superuser');
    $this->test_user->update(['locale' => 'de']);
    $applicant = Event::fakeFor(fn () => User::factory()->create(['locale' => 'en']));
    $application = $applicant->application()->create(['corporation_id' => $this->test_character->corporation_id]);

    $this->actingAs($this->test_user)
        ->post(route('impersonate.recruit', ['application_id' => $application->id]))
        ->assertSessionHas('success', "Impersonating {$applicant->mainCharacter->name}");
});

test('the end of an impersonation after the decision is explained in the language of the recruiter', function (string $recruiterLocale, string $applicantLocale, string $message) {
    assignPermission($this->test_user, 'superuser');
    $this->test_user->update(['locale' => $recruiterLocale]);
    $applicant = Event::fakeFor(fn () => User::factory()->create(['locale' => $applicantLocale]));
    $application = $applicant->application()->create(['corporation_id' => $this->test_character->corporation_id]);

    $this->actingAs($this->test_user)->post(route('impersonate.recruit', ['application_id' => $application->id]));
    $application->update(['status' => 'rejected']);

    $this->get(route('home'))
        ->assertRedirect(route('recruitment.reviews'))
        ->assertSessionHas('warning', $message);
    $this->assertAuthenticatedAs($this->test_user);
})->with([
    'German recruiter' => ['de', 'en', 'Diese Bewerbung ist nicht mehr offen. Du bist deshalb nicht mehr in diesem Account angemeldet.'],
    'English recruiter' => ['en', 'de', 'This application is no longer open, so the impersonation has ended.'],
]);

test('a refused EVE login during an impersonation is explained in German', function () {
    assignPermission($this->test_user, 'superuser');
    $user = Event::fakeFor(fn () => User::factory()->create(['locale' => 'de']));

    $this->actingAs($this->test_user)->post(route('impersonate.start', $user->id));

    $this->get(route('auth.eve'))
        ->assertRedirect(route('home'))
        ->assertSessionHas('error', 'Du bist als anderer Nutzer angemeldet. Beende das, bevor du dich mit einem Charakter anmeldest.');
});

test('an unresolved id is called unknown in the language of the user', function (array $entity, string $name) {
    $this->test_user->update(['locale' => 'de']);
    cache(['entityById:98000123' => ['id' => 98000123, ...$entity]]);

    $this->actingAs($this->test_user)
        ->get(route('resolve.id', 98000123))
        ->assertOk()
        ->assertExactJson(['id' => 98000123, ...$entity, 'name' => $name]);
    expect(cache('entityById:98000123')['name'])->toBe($entity['name']);
})->with([
    'unresolved' => [['name' => 'Unknown'], 'Unbekannt'],
    'character of that name' => [['name' => 'Unknown', 'character_id' => 98000123], 'Unknown'],
    'corporation of that name' => [['name' => 'Unknown', 'corporation_id' => 98000123], 'Unknown'],
    'alliance of that name' => [['name' => 'Unknown', 'alliance_id' => 98000123], 'Unknown'],
]);

test('the error page of an unknown URL follows the language', function (Closure $request) {
    $request->call($this)->get('/no-such-page')
        ->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page->component('Error')->where('locale', 'de')->where('jsonTranslations.Language', 'Sprache'));
})->with([
    'browser' => [fn () => $this->withHeader('Accept-Language', 'de')],
    'session' => [fn () => $this->withCookie(config('session.cookie'), storedSession(['locale' => 'de']))],
    'account' => [function () {
        $this->test_user->update(['locale' => 'de']);

        return $this->withCookie(config('session.cookie'), storedSession([auth()->guard()->getName() => $this->test_user->id]));
    }],
]);

test('an unknown URL does not change the session', function () {
    $id = storedSession(['locale' => 'de', '_flash' => ['new' => ['success'], 'old' => []], 'success' => 'Saved', '_previous' => ['url' => 'http://localhost/home']]);
    $stored = resolve('session')->driver()->getHandler()->read($id);

    $this->withCookie(config('session.cookie'), $id)->get('/no-such-page')->assertNotFound();
    expect(resolve('session')->driver()->getHandler()->read($id))->toBe($stored);
});

test('the error page of an unknown URL opens while the database is down', function () {
    $id = storedSession([auth()->guard()->getName() => $this->test_user->id]);
    $connection = config('database.default');
    config(['database.default' => 'offline']);

    try {
        $this->withCookie(config('session.cookie'), $id)->get('/no-such-page')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->component('Error')->where('user', '')->where('sidebar', []));
    } finally {
        config(['database.default' => $connection]);
    }
});

test('the first response names its language', function (string $url) {
    $this->withHeader('Accept-Language', 'de')->get($url)->assertSee('<html lang="de">', false);
})->with(['/login', '/no-such-page']);

test('the error page of a deleted record follows the language', function () {
    Route::middleware('web')->get('/users/{user}', fn (User $user) => $user->id);

    $this->withSession(['locale' => 'de'])->get('/users/999999999')
        ->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page->component('Error')->where('locale', 'de'));
});

test('the kind behind a suggested item is German', function () {
    $this->test_user->update(['locale' => 'de']);
    Type::factory()->create([
        'name' => 'TypeName',
        'group_id' => Group::factory()->create([
            'name' => 'GroupName',
            'category_id' => Category::factory()->create(['name' => 'CategoryName']),
        ]),
    ]);

    foreach (['Type' => 'TypeName (Typ)', 'Group' => 'GroupName (Gruppe)', 'Category' => 'CategoryName (Kategorie)'] as $search => $name) {
        $this->actingAs($this->test_user)
            ->get(route('autosuggestion.typesOrGroupOrCategories', ['search' => $search]))
            ->assertOk()
            ->assertJsonPath('0.name', $name);
    }
});

test('the name of an unknown structure is German', function () {
    $this->test_user->update(['locale' => 'de']);

    $this->actingAs($this->test_user)
        ->get(route('get.manual_location', 1234567))
        ->assertOk()
        ->assertJson(['name' => 'Unbekannte Struktur (1234567)']);
});

/*
 * Validation — Laravel ships its messages in English only.
 */

test('the messages of the forms are German', function (array $rules, array $data, string $message) {
    app()->setLocale('de');

    expect(Validator::make($data, $rules)->errors()->first())->toBe($message);
})->with([
    'group name' => [['name' => ['required']], [], '„Name“ muss ausgefüllt sein.'],
    'comment' => [['comment' => 'required'], [], '„Kommentar“ muss ausgefüllt sein.'],
    'schedule' => [['expression' => 'required'], [], '„Zeitplan“ muss ausgefüllt sein.'],
    'rejection' => [['explanation' => 'required_if:decision,rejected'], ['decision' => 'rejected'], 'Bitte begründe die Ablehnung.'],
    'permission' => [['permissions.*' => 'in:a'], ['permissions' => ['b']], 'Der Wert für „Berechtigung“ ist ungültig.'],
    'too long' => [['name' => 'string|max:255'], ['name' => str_repeat('a', 256)], '„Name“ darf höchstens 255 Zeichen haben.'],
    'too few' => [['stages' => 'array|min:1'], ['stages' => []], '„Prüfungsstufen“ braucht mehr Einträge (mindestens 1).'],
    'wrong type' => [['corporation_id' => 'integer'], ['corporation_id' => 'x'], '„Corporation“ muss eine ganze Zahl sein.'],
]);

test('a known location is refused in German', function () {
    $this->test_user->update(['locale' => 'de']);
    $location = Location::factory()->for(Station::factory(), 'locatable')->create();

    $this->actingAs($this->test_user)
        ->post(route('post.manual_location'), ['name' => 'Home', 'location_id' => $location->location_id, 'solar_system_id' => 30000142])
        ->assertSessionHasErrors(['location_id' => 'Dieser Standort hat bereits einen Namen.']);
});

test('a missing or outdated suggestion for a location is refused in German', function (array $data, string $message) {
    assignPermission($this->test_user, 'superuser');
    $this->test_user->update(['locale' => 'de']);

    $this->actingAs($this->test_user)
        ->post(route('accept.manual_locations'), ['location_id' => 1, ...$data])
        ->assertSessionHasErrors(['id' => $message]);
})->with([
    'missing' => [[], 'Bitte wähle einen Vorschlag.'],
    'outdated' => [['id' => 2], 'Diesen Vorschlag gibt es nicht mehr.'],
]);

test('a field called id keeps the general message', function () {
    app()->setLocale('de');

    expect(Validator::make([], ['id' => ['required']])->errors()->first())->toBe('„id“ muss ausgefüllt sein.');
});

test('the validation messages stay English without a German user', function () {
    expect(Validator::make([], ['name' => ['required']])->errors()->first())->toBe('The name field is required.');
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
