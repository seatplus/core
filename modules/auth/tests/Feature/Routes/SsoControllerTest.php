<?php

/*
 * MIT License
 *
 * Copyright (c) 2019, 2020 Felix Huber
 *
 * Permission is hereby granted, free of charge, to any person obtaining a copy
 * of this software and associated documentation files (the "Software"), to deal
 * in the Software without restriction, including without limitation the rights
 * to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
 * copies of the Software, and to permit persons to whom the Software is
 * furnished to do so, subject to the following conditions:
 *
 * The above copyright notice and this permission notice shall be included in all
 * copies or substantial portions of the Software.
 *
 * THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
 * IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
 * FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
 * AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
 * LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
 * OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
 * SOFTWARE.
 */

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Seatplus\Auth\Jobs\UserRoleSync;

it('works for non authed users', function () {
    $abstractUser = createSocialiteUser();
    $character_id = data_get($abstractUser, 'attributes.character_id');

    $provider = Mockery::mock(Provider::class);
    $provider->shouldReceive('user')->andReturn($abstractUser);

    Socialite::shouldReceive('driver')->with('eveonline')->andReturn($provider);

    $this->assertDatabaseMissing('refresh_tokens', [
        'character_id' => $character_id,
    ]);

    Event::fakeFor(function () {
        $response = $this->get(route('auth.eve.callback'));

        $response->assertRedirect();
    });

    $this->assertDatabaseHas('refresh_tokens', [
        'character_id' => $character_id,
    ]);
});

it('returns error if scopes changed', function () {
    $abstractUser = createSocialiteUser();

    $provider = Mockery::mock(Provider::class);
    $provider->shouldReceive('user')->andReturn($abstractUser);

    Socialite::shouldReceive('driver')->with('eveonline')->andReturn($provider);

    $this->actingAs($this->test_user);

    session([
        'sso_scopes' => ['test'],
        'rurl' => '/home',
    ]);

    $this->get(route('auth.eve.callback'));

    expect(session('error'))->toBe('Something might have gone wrong. You might have changed the requested scopes on esi, please refer from doing so.');
});

test('one can add another character', function () {
    // Setup character user

    $abstractUser = createSocialiteUser(null, config('eveapi.scopes.minimum'));

    $provider = Mockery::mock(Provider::class);
    $provider->shouldReceive('user')->andReturn($abstractUser);

    Socialite::shouldReceive('driver')->with('eveonline')->andReturn($provider);

    // Mock Esi Response

    $this->actingAs($this->test_user);

    session([
        'sso_scopes' => config('eveapi.scopes.minimum'),
        'rurl' => '/home',
    ]);

    // expect test_user only to have one character
    expect($this->test_user->characterUsers)->toHaveCount(1);

    // assert no UserRolesSync job has been dispatched
    Queue::assertNothingPushed();

    $result = $this->get(route('auth.eve.callback'));

    // adding a character always lands on the dashboard, not the page the button was on (rurl)
    $result->assertRedirect('/');

    // assert no UserRolesSync job has been dispatched
    Queue::assertPushedOn('high', UserRoleSync::class, fn (UserRoleSync $job): bool => $job->user->is($this->test_user));

    // assert that no error is present
    expect(session('error'))->toBeNull();

    expect(session('success'))->toBe('Character added/updated successfully');

    expect($this->test_user->refresh()->characterUsers)->toHaveCount(2);
});
