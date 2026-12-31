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
use Laravel\Socialite\Facades\Socialite;

beforeEach(function () {
    Event::fake();

    Socialite::shouldReceive('driver->scopes->redirect')->andReturn('');
});

test('one can request another scope', function () {
    // 1. Create refresh_token
    createRefreshTokenWithScopes(['a', 'b']);

    expect($this->test_character->refreshToken->scopes)
        ->toBeArray()
        ->toBe(['a', 'b']);

    $add_scopes = implode(',', ['1', '2']);

    $response = $this->actingAs($this->test_user)->get(route('auth.eve.step_up', [
        'character_id' => $this->test_character->character_id,
        'add_scopes' => $add_scopes,
    ]));

    expect(session('step_up'))->toEqual($this->test_character->character_id)
        ->and(session('sso_scopes'))->toEqual(['a', 'b', '1', '2']);
});

test('one can request another scope for a deleted token', function () {
    // Delete the token
    $token = $this->test_character->refreshToken;
    $token->delete();

    expect($this->test_character->refresh()->refreshToken)
        ->toBeNull();

    $add_scopes = implode(',', ['1', '2']);

    $response = $this->actingAs($this->test_user)->get(route('auth.eve.step_up', [
        'character_id' => $this->test_character->character_id,
        'add_scopes' => $add_scopes,
    ]));

    expect(session('step_up'))->toEqual($this->test_character->character_id)
        ->and(session('sso_scopes'))->toEqual(['1', '2']);
});

test('one can not request another scope for a character not associated to the user', function () {
    $response = $this->actingAs($this->test_user)->get(route('auth.eve.step_up', [
        'character_id' => 123,
    ]));

    $response->assertSessionHas('error', 'character must belong to your account');
});

test('the refusal of a foreign character is German for a German user', function () {
    app()->setLocale('de');

    $this->actingAs($this->test_user)->get(route('auth.eve.step_up', ['character_id' => 123]))
        ->assertSessionHas('error', 'Der Charakter muss zu deinem Account gehören.');
});

test('step-up stores the explicit redirect origin as the return url', function () {
    createRefreshTokenWithScopes(['a', 'b']);

    $this->actingAs($this->test_user)->get(route('auth.eve.step_up', [
        'character_id' => $this->test_character->character_id,
        'add_scopes' => '1,2',
        'redirect' => '/character/wallet',
    ]));

    expect(session('rurl'))->toBe('/character/wallet');
});

test('step-up rejects a non-local redirect origin and falls back to /', function (string $redirect) {
    createRefreshTokenWithScopes(['a', 'b']);

    $this->actingAs($this->test_user)->get(route('auth.eve.step_up', [
        'character_id' => $this->test_character->character_id,
        'add_scopes' => '1,2',
        'redirect' => $redirect,
    ]));

    expect(session('rurl'))->toBe('/');
})->with([
    'absolute url' => 'https://evil.example.com/phish',
    'protocol-relative' => '//evil.example.com',
    'backslash trick' => '/\\evil.example.com',
]);
