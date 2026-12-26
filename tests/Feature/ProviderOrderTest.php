<?php

use Illuminate\Foundation\PackageManifest;
use Laravel\Socialite\Facades\Socialite;
use Seatplus\Auth\AuthenticationServiceProvider;
use Seatplus\Eveapi\EveapiServiceProvider;
use Seatplus\Web\WebServiceProvider;
use SocialiteProviders\Eveonline\Provider;
use SocialiteProviders\Manager\ServiceProvider as SocialiteManagerServiceProvider;
use Spatie\Permission\PermissionServiceProvider;

it('registers the modules before the packages they override', function () {
    $providers = [
        AuthenticationServiceProvider::class,
        EveapiServiceProvider::class,
        WebServiceProvider::class,
        SocialiteManagerServiceProvider::class,
        PermissionServiceProvider::class,
    ];

    $configured = array_values(array_intersect(config('app.providers'), $providers));
    $discovered = app(PackageManifest::class)->providers();

    expect($configured)->toBe($providers)
        ->and(array_intersect($discovered, $providers))->toBeEmpty();
});

it('boots the modules before spatie/laravel-permission', function () {
    $providers = [
        AuthenticationServiceProvider::class,
        EveapiServiceProvider::class,
        WebServiceProvider::class,
        PermissionServiceProvider::class,
    ];

    expect(array_values(array_intersect(array_keys(app()->getLoadedProviders()), $providers)))->toBe($providers);
});

it('resolves the EVE Online socialite driver', function () {
    expect(Socialite::driver('eveonline'))->toBeInstanceOf(Provider::class);
});
