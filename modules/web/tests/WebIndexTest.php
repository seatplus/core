<?php

use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Seatplus\Auth\Models\CharacterUser;
use Seatplus\Auth\Models\User;
use Seatplus\Web\Tests\TestCase;

uses(TestCase::class);

test('redirects to login if unauthorized', function () {
    $response = $this->get('/home');

    $response->assertRedirect('login');
});

test('redirects to login vue component if unauthorized', function () {
    $response = $this->followingRedirects()
        ->get('/home');

    $response->assertInertia(fn (Assert $page) => $page->component('Auth/Login'));
});

test('redirects to home if authorized', function () {
    $response = $this->actingAs($this->test_user)
        ->get('/home');

    $response->assertInertia(fn (Assert $page) => $page->component('Dashboard/Index'));

    $this->assertAuthenticatedAs($this->test_user);
    expect(auth()->check())->toBeTrue();
});

test('dashboard lists an added character as pending until its data is loaded', function () {
    $pending = CharacterUser::factory()->create([
        'user_id' => $this->test_user->id,
        'character_id' => 95725047,
    ]);
    CharacterUser::factory()->create([
        'user_id' => Event::fakeFor(fn () => User::factory()->create())->id,
        'character_id' => 95725048,
    ]);
    $loaded_ids = $this->test_user->characters()->pluck('character_infos.character_id');

    $this->actingAs($this->test_user)
        ->get('/home')
        ->assertInertia(fn (Assert $page) => $page
            ->has('characters', $loaded_ids->count())
            ->where('pending_character_ids', [$pending->character_id])
        );
});

test('dashboard has no pending characters once all data is loaded', function () {
    $this->actingAs($this->test_user)
        ->get('/home')
        ->assertInertia(fn (Assert $page) => $page->where('pending_character_ids', []));
});

test('logout if authorized', function () {
    $response = $this->actingAs($this->test_user)
        ->followingRedirects()
        ->post(route('logout'));

    expect(auth()->check())->toBeFalse();
});
