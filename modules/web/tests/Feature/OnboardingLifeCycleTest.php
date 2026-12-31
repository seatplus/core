<?php

use Inertia\Testing\AssertableInertia;
use Seatplus\Eveapi\Models\Application;
use Seatplus\Web\Http\Middleware\OnboardingMiddleware;
use Seatplus\Web\Models\Onboarding;
use Seatplus\Web\Models\Recruitment\Enlistment;

use function Pest\Laravel\actingAs;

it('throws error when turned off and navigated to onboarding if turned off', function () {
    config()->set('web.config.ONBOARDING', false);

    actingAs($this->test_user);

    $response = $this->get(route('onboarding'))->assertStatus(500);
});

it('redirects to onboarding if turned on', function () {
    config()->set('web.config.ONBOARDING', true);

    actingAs($this->test_user);

    expect($this->test_user->created_at->diffInMinutes(now()))->not()->toBeGreaterThan(60);

    $response = $this->get(route('home'))
        ->assertRedirect(route('onboarding'));
});

it('does not redirect to onboarding if user has been created longer then an hour ago', function () {
    config()->set('web.config.ONBOARDING', true);

    $this->test_user->created_at = now()->subHour();

    $this->test_user->save();

    actingAs($this->test_user);

    $this->get(route('home'))
        ->assertOk();
});

it('does not redirect to onboarding if user has completed onboarding', function () {
    config()->set('web.config.ONBOARDING', true);

    actingAs($this->test_user);

    Onboarding::create([
        'user_id' => $this->test_user->getAuthIdentifier(),
    ]);

    $this->get(route('home'))
        ->assertOk();
});

it('shows onboarding page', function () {
    config()->set('web.config.ONBOARDING', true);

    actingAs($this->test_user);

    $this->withoutMiddleware(OnboardingMiddleware::class);

    $response = $this->get(route('onboarding'));

    $response->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Onboarding/Index'));
});

it('completes onboarding', function () {
    config()->set('web.config.ONBOARDING', true);

    actingAs($this->test_user);

    $this->withoutMiddleware(OnboardingMiddleware::class);

    expect(Onboarding::all())->toBeEmpty();

    $this->post(route('onboarding.complete'))
        ->assertRedirect(route('home'));

    expect(Onboarding::firstWhere('user_id', $this->test_user->getAuthIdentifier()))->toBeInstanceOf(Onboarding::class);
});

it('leads a new user through the onboarding without a redirect loop', function () {
    config()->set('web.config.ONBOARDING', true);
    actingAs($this->test_user);

    $this->get(route('onboarding'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Onboarding/Index'));
    $this->post(route('onboarding.complete'))->assertRedirect(route('home'));
    $this->get(route('home'))->assertOk();
});

it('returns to the last step after the user has left the onboarding', function () {
    config()->set('web.config.ONBOARDING', true);
    actingAs($this->test_user);

    $this->get(route('onboarding', ['step' => 3]))->assertOk();

    $this->get(route('home'))->assertRedirect(route('onboarding', ['step' => 3]));
});

it('lets a new user apply during the onboarding', function () {
    config()->set('web.config.ONBOARDING', true);
    $corporation_id = $this->test_character->corporation->corporation_id;
    Enlistment::query()->create(['corporation_id' => $corporation_id, 'type' => 'user']);

    actingAs($this->test_user)
        ->from(route('onboarding'))
        ->post(route('post.application'), ['corporation_id' => $corporation_id])
        ->assertRedirect(route('onboarding'));

    expect(Application::query()->where('corporation_id', $corporation_id)->exists())->toBeTrue();
});

it('answers the background requests of the onboarding', function () {
    config()->set('web.config.ONBOARDING', true);

    $status = actingAs($this->test_user)
        ->getJson(route('resolve.id', $this->test_character->character_id))
        ->status();

    expect($status)->not->toBe(302);
});
