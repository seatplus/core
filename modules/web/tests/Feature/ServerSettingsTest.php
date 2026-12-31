<?php

use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Auth\Models\User;
use Seatplus\Eveapi\Models\Application;
use Seatplus\Eveapi\Services\SeatplusVersion;

beforeEach(function () {
    $permission = Permission::findOrCreate('superuser');

    $this->test_user->givePermissionTo($permission);

    // now re-register all the roles and permissions
});

it('has users list', function () {
    // A second user whose character/refreshToken is not pre-loaded — UserRessource reads each
    // character's refreshToken for its scopes, so the list query must eager-load it (strict mode
    // would otherwise raise a LazyLoadingViolationException, as it did on /configuration/settings).
    Event::fakeFor(fn () => User::factory()->create());

    $response = $this->actingAs($this->test_user)
        ->get(route('server.settings'));

    $response->assertInertia(fn (Assert $page) => $page->component('Configuration/UserList'));
});

it('shows the installed version to superusers', function () {
    $this->actingAs($this->test_user)
        ->get(route('server.settings'))
        ->assertInertia(fn (Assert $page) => $page->where('seatplusVersion', SeatplusVersion::current()));

    $this->actingAs(Event::fakeFor(fn () => User::factory()->create()))
        ->get(route('server.settings'))
        ->assertForbidden();
});

it('shares the settings navigation as a prop', function () {
    $response = $this->actingAs($this->test_user)
        ->get(route('server.settings'));

    $response->assertInertia(fn (Assert $page) => $page
        ->has('settingsNavigation', count(config('web.settings')))
        ->where('settingsNavigation.0.route', 'server.settings')
        ->where('settingsNavigation.0.icon', 'UserCircleIcon')
        ->missing('settingsNavigation.0.logo')
    );
});

it('has server scopes', function () {
    $response = $this->actingAs($this->test_user)
        ->get(route('settings.scopes'));

    $response->assertInertia(fn (Assert $page) => $page->component('Configuration/Scopes/OverviewScopeSettings'));
});

test('one can impersionate', function () {
    $user_two = Event::fakeFor(fn () => User::factory()->create());

    $response = $this->actingAs($this->test_user)
        ->post(route('impersonate.start', $user_two->id));

    $this->assertAuthenticatedAs($user_two);
});

test('one can stop impersionate', function () {
    $user_two = Event::fakeFor(fn () => User::factory()->create());

    $this->actingAs($this->test_user)
        ->post(route('impersonate.start', $user_two->id));

    $this->assertAuthenticatedAs($user_two);

    $this->actingAs($user_two)
        ->post(route('impersonate.stop'));

    $this->assertAuthenticatedAs($this->test_user);
});

test('impersonation cannot be started with a GET request', function () {
    $user_two = Event::fakeFor(fn () => User::factory()->create());

    $this->actingAs($this->test_user)
        ->get(route('impersonate.start', $user_two->id))
        ->assertMethodNotAllowed();

    $this->assertAuthenticatedAs($this->test_user);
    expect(session()->has('impersonation_origin'))->toBeFalse();
});

test('impersonation cannot be stopped with a GET request', function () {
    $user_two = Event::fakeFor(fn () => User::factory()->create());

    $this->actingAs($user_two)
        ->withSession(['impersonation_origin' => $this->test_user, 'route' => route('home')])
        ->get(route('impersonate.stop'))
        ->assertMethodNotAllowed();

    $this->assertAuthenticatedAs($user_two);
    expect(session()->has('impersonation_origin'))->toBeTrue();
});

test('a non superuser cannot start impersonation', function () {
    [$user_two, $user_three] = Event::fakeFor(fn () => User::factory()->count(2)->create());

    $this->actingAs($user_two)
        ->post(route('impersonate.start', $user_three->id))
        ->assertForbidden();

    $this->assertAuthenticatedAs($user_two);
    expect(session()->has('impersonation_origin'))->toBeFalse();
});

test('impersonation cannot be started while already impersonating', function () {
    // $origin is the real user, already impersonating the superuser $this->test_user.
    [$origin, $user_three] = Event::fakeFor(fn () => User::factory()->count(2)->create());

    $this->actingAs($this->test_user)
        ->withSession(['impersonation_origin' => $origin, 'route' => route('home')])
        ->post(route('impersonate.start', $user_three->id))
        ->assertForbidden()
        ->assertSessionHas('impersonation_origin', fn (User $user) => $user->is($origin));

    $this->assertAuthenticatedAs($this->test_user);
});

test('impersonating an unknown user is not found', function () {
    $this->actingAs($this->test_user)
        ->post(route('impersonate.start', 999_999_999))
        ->assertNotFound()
        ->assertSessionMissing('impersonation_origin');

    $this->assertAuthenticatedAs($this->test_user);
});

test('an impersonation from the user list does not depend on an application', function () {
    $user_two = Event::fakeFor(fn () => User::factory()->create());
    Application::factory()->create([
        'applicationable_type' => User::class,
        'applicationable_id' => $user_two->getKey(),
        'status' => 'rejected',
    ]);

    $this->actingAs($this->test_user)->post(route('impersonate.start', $user_two->id));
    $this->get(route('home'));

    $this->assertAuthenticatedAs($user_two);
});
