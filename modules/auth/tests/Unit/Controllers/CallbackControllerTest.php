<?php

use Laravel\Socialite\Contracts\Factory as Socialite;
use Mockery\MockInterface;
use Seatplus\Auth\Http\Actions\Sso\FindOrCreateUserAction;
use Seatplus\Auth\Http\Actions\Sso\UpdateRefreshTokenAction;
use Seatplus\Auth\Http\Controllers\Auth\CallbackController;
use Seatplus\Auth\Models\User;
use Seatplus\Auth\Services\AuthenticationService;
use SocialiteProviders\Manager\OAuth2\User as SocialiteUser;

it('redirects back with error message on login failure', function () {

    /** @var SocialiteUser&MockInterface $socialite_user */
    $socialite_user = Mockery::mock(SocialiteUser::class, function (MockInterface $mock) {
        $mock->makePartial();
    });

    $socialite_user->attributes = [
        'character_id' => '1', // EVE SSO provider returns this as a string
        'character_owner_hash' => faker()->sha256,
    ];
    $socialite_user->token = 'token';
    $socialite_user->refreshToken = 'refreshToken';
    $socialite_user->expiresIn = 12 * 60; // let's just say 12 minutes
    $socialite_user->user = [
        'scp' => ['esi-skills.read_skills.v1', 'esi-skills.read_skillqueue.v1'],
    ];

    $social = Mockery::mock(Socialite::class, function (MockInterface $social) use ($socialite_user) {
        $social->shouldReceive('driver->user')->andReturn($socialite_user);
    });

    $find_or_create_user_action = Mockery::mock(FindOrCreateUserAction::class, function (MockInterface $mock) {
        $mock->shouldReceive('__invoke')->andReturn(Mockery::mock(User::class));
    });

    $update_refresh_token_action = Mockery::mock(UpdateRefreshTokenAction::class, function (MockInterface $mock) {
        $mock->shouldReceive('__invoke')->andReturnNull();
    });

    $authenticationService = Mockery::mock(AuthenticationService::class, function (MockInterface $mock) {
        $mock->shouldReceive('isUserAuthenticated')->andReturnFalse();
        $mock->shouldReceive('getSessionValue')->with('step_up')->andReturnNull();
        $mock->shouldReceive('loginUser')->andReturnFalse();
    });

    $controller = new CallbackController($authenticationService);

    $controller($social, $find_or_create_user_action, $update_refresh_token_action);

    expect(session('error'))->toBe('Login failed. Please contact your administrator.');
});

it('redirects back if different character id is provided', function () {
    /** @var SocialiteUser&MockInterface $socialite_user */
    $socialite_user = Mockery::mock(SocialiteUser::class, function (MockInterface $mock) {
        $mock->makePartial();
    });

    $socialite_user->attributes = [
        'character_id' => '1', // EVE SSO provider returns this as a string
        'character_owner_hash' => faker()->sha256,
    ];
    $socialite_user->token = 'token';
    $socialite_user->refreshToken = 'refreshToken';
    $socialite_user->expiresIn = 12 * 60; // let's just say 12 minutes
    $socialite_user->user = [
        'scp' => ['esi-skills.read_skills.v1', 'esi-skills.read_skillqueue.v1'],
    ];

    $social = Mockery::mock(Socialite::class, function (MockInterface $social) use ($socialite_user) {
        $social->shouldReceive('driver->user')->andReturn($socialite_user);
    });

    $find_or_create_user_action = Mockery::mock(FindOrCreateUserAction::class, function (MockInterface $mock) {
        $mock->shouldReceive('__invoke')->andReturn(Mockery::mock(User::class));
    });

    $update_refresh_token_action = Mockery::mock(UpdateRefreshTokenAction::class, function (MockInterface $mock) {
        $mock->shouldReceive('__invoke')->andReturnNull();
    });

    $authenticationService = Mockery::mock(AuthenticationService::class, function (MockInterface $mock) {
        $mock->shouldReceive('isUserAuthenticated')->andReturnTrue();
        $mock->shouldReceive('getSessionValue')->with('sso_scopes')->andReturn(['esi-skills.read_skills.v1', 'esi-skills.read_skillqueue.v1']);
        $mock->shouldReceive('getSessionValue')->with('step_up')->andReturn(2);
        $mock->shouldReceive('flashMessage')
            ->once()
            ->with('error', 'Please make sure to select the same character to step up on CCP as on seatplus.')
            ->andReturnNull();
    });

    $controller = new CallbackController($authenticationService);

    // The assertion is the flashMessage()/setIntendedUrl() Mockery expectation above;
    // __invoke() has a declared return type, so asserting it proves nothing.
    $controller($social, $find_or_create_user_action, $update_refresh_token_action);
});

it('sets the stored return url as the intended url on a fresh login', function () {
    session(['rurl' => '/some/return/path']);

    /** @var SocialiteUser&MockInterface $socialite_user */
    $socialite_user = Mockery::mock(SocialiteUser::class, function (MockInterface $mock) {
        $mock->makePartial();
    });

    $socialite_user->attributes = [
        'character_id' => '1', // EVE SSO provider returns this as a string
        'character_owner_hash' => faker()->sha256,
    ];
    $socialite_user->token = 'token';
    $socialite_user->refreshToken = 'refreshToken';
    $socialite_user->expiresIn = 12 * 60; // let's just say 12 minutes
    $socialite_user->user = [
        'scp' => ['esi-skills.read_skills.v1', 'esi-skills.read_skillqueue.v1'],
    ];

    $social = Mockery::mock(Socialite::class, function (MockInterface $social) use ($socialite_user) {
        $social->shouldReceive('driver->user')->andReturn($socialite_user);
    });

    $find_or_create_user_action = Mockery::mock(FindOrCreateUserAction::class, function (MockInterface $mock) {
        $mock->shouldReceive('__invoke')->andReturn($this->test_user);
    });

    $update_refresh_token_action = Mockery::mock(UpdateRefreshTokenAction::class, function (MockInterface $mock) {
        $mock->shouldReceive('__invoke')->andReturnNull();
    });

    // Not authenticated + no step_up => this is not an add-character flow, so the stored
    // return url must be handed to the intended url (CallbackController line 50-52).
    $authenticationService = Mockery::mock(AuthenticationService::class, function (MockInterface $mock) {
        $mock->shouldReceive('isUserAuthenticated')->andReturnFalse();
        $mock->shouldReceive('getSessionValue')->with('step_up')->andReturnNull();
        $mock->shouldReceive('setIntendedUrl')->once()->with('/some/return/path')->andReturnNull();
        $mock->shouldReceive('loginUser')->andReturnTrue();
        $mock->shouldReceive('flashMessage')->once()->with('success', 'Character added/updated successfully')->andReturnNull();
    });

    $controller = new CallbackController($authenticationService);

    // The assertion is the flashMessage()/setIntendedUrl() Mockery expectation above;
    // __invoke() has a declared return type, so asserting it proves nothing.
    $controller($social, $find_or_create_user_action, $update_refresh_token_action);
});
