<?php

use Inertia\Testing\AssertableInertia as Assert;
use Seatplus\Auth\Models\Permissions\Permission;

beforeEach(function () {
    $this->operator = ['name' => 'Jita Bears', 'contact' => 'privacy@example.com', 'text' => 'Hosted in Iceland.'];
});

it('shows the privacy page without a login', function () {
    $this->get(route('privacy'))->assertInertia(fn (Assert $page) => $page
        ->component('Privacy')
        ->where('operator', ['name' => null, 'contact' => null, 'text' => null])
        ->where('summary', trans('web::privacy.summary'))
        ->has('highlights', count(trans('web::privacy.highlights')))
        ->has('sections', count(trans('web::privacy.sections')))
        ->where('sections.0.title', 'Your account'));
});

it('shows the privacy page to logged-in users in their language', function () {
    $this->test_user->update(['locale' => 'de']);

    $this->actingAs($this->test_user)->get(route('privacy'))->assertInertia(fn (Assert $page) => $page
        ->component('Privacy')
        ->where('sections.0.title', 'Dein Account'));
});

it('suggests a text that nobody else sees before it is saved', function () {
    $this->test_user->givePermissionTo(Permission::findOrCreate('superuser'));

    $this->actingAs($this->test_user)->get(route('settings.privacy'))->assertInertia(fn (Assert $page) => $page
        ->component('Configuration/PrivacySettings')
        ->where('is_saved', false)
        ->where('operator', ['name' => null, 'contact' => null, 'text' => trans('web::privacy.suggested_text')]));

    $this->get(route('privacy'))->assertInertia(fn (Assert $page) => $page->where('operator.text', null));
});

it('publishes the details of the operator', function () {
    $this->test_user->givePermissionTo(Permission::findOrCreate('superuser'));

    $this->actingAs($this->test_user)
        ->put(route('settings.privacy.update'), $this->operator)
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    $this->get(route('privacy'))->assertInertia(fn (Assert $page) => $page->where('operator', $this->operator));
    $this->get(route('settings.privacy'))->assertInertia(fn (Assert $page) => $page
        ->where('is_saved', true)
        ->where('operator', $this->operator));
});

it('does not suggest the text again after it was removed', function () {
    $this->test_user->givePermissionTo(Permission::findOrCreate('superuser'));

    $this->actingAs($this->test_user)->put(route('settings.privacy.update'), ['name' => '', 'contact' => '', 'text' => '']);

    $this->get(route('settings.privacy'))->assertInertia(fn (Assert $page) => $page
        ->where('is_saved', true)
        ->where('operator', ['name' => null, 'contact' => null, 'text' => null]));
});

it('rejects values that are too long', function () {
    $this->test_user->givePermissionTo(Permission::findOrCreate('superuser'));

    $this->actingAs($this->test_user)
        ->put(route('settings.privacy.update'), [
            'name' => str_repeat('a', 256),
            'contact' => str_repeat('a', 256),
            'text' => str_repeat('a', 20_001),
        ])
        ->assertSessionHasErrors(['name', 'contact', 'text']);
});

it('lets only superusers change the details', function () {
    $this->actingAs($this->test_user);

    $this->get(route('settings.privacy'))->assertForbidden();
    $this->put(route('settings.privacy.update'), $this->operator)->assertForbidden();
});
