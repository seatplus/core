<?php

use App\Providers\AppServiceProvider;
use Seatplus\Auth\AuthenticationServiceProvider;
use Seatplus\Eveapi\EveapiServiceProvider;
use Seatplus\Web\WebServiceProvider;
use SocialiteProviders\Manager\ServiceProvider as SocialiteManagerServiceProvider;
use Spatie\Permission\PermissionServiceProvider;

// The modules override what the Socialite manager and Permission providers bind, so both stay excluded from discovery and listed after them.
return [
    AuthenticationServiceProvider::class,
    EveapiServiceProvider::class,
    WebServiceProvider::class,
    SocialiteManagerServiceProvider::class,
    PermissionServiceProvider::class,
    AppServiceProvider::class,
];
