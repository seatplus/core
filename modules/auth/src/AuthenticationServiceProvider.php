<?php

declare(strict_types=1);

/*
 * MIT License
 *
 * Copyright (c) 2019, 2020, 2021 Felix Huber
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

namespace Seatplus\Auth;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Laravel\Socialite\Contracts\Factory;
use Laravel\Socialite\SocialiteManager;
use Seatplus\Auth\Enums\AuthPermission;
use Seatplus\Auth\Listeners\ReactOnCharacterEnteredDoomheim;
use Seatplus\Auth\Listeners\ReactOnCharacterFirstAffiliated;
use Seatplus\Auth\Listeners\ReactOnEsiScopesChanged;
use Seatplus\Auth\Listeners\ReactOnFreshRefreshToken;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Auth\Models\Permissions\Role;
use Seatplus\Auth\Models\User;
use Seatplus\Auth\Observers\ApplicationObserver;
use Seatplus\Auth\Observers\SsoScopeObserver;
use Seatplus\Eveapi\Events\CharacterEnteredDoomheim;
use Seatplus\Eveapi\Events\CharacterFirstAffiliated;
use Seatplus\Eveapi\Events\EsiScopesChanged;
use Seatplus\Eveapi\Events\RefreshTokenCreated;
use Seatplus\Eveapi\Models\Application;
use Seatplus\Eveapi\Models\SsoScopes;
use SocialiteProviders\Eveonline\EveonlineExtendSocialite;
use SocialiteProviders\Eveonline\Provider;
use SocialiteProviders\Manager\SocialiteWasCalled;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

class AuthenticationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Add Migrations
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations/');

        // Add routes
        $this->loadRoutesFrom(__DIR__.'/../routes/routes.php');

        // Add event listeners
        $this->addEventListeners();

        // Add translations
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'auth');

        // Add GateLogic
        Gate::before(function (User $user, string $ability): ?bool {
            try {
                return $user->hasPermissionTo(AuthPermission::Superuser->value) ? true : null;
            } catch (PermissionDoesNotExist) {
                return null;
            }
        });

        // Add observer
        SsoScopes::observe(SsoScopeObserver::class);
        Application::observe(ApplicationObserver::class);

    }

    #[\Override]
    public function register(): void
    {
        // Register the Socialite Factory.
        // From: Laravel\Socialite\SocialiteServiceProvider
        $this->app->singleton(fn (Container $app): Factory => new SocialiteManager($app));

        // Slap in the Eveonline Socialite Provider
        $socialite = $this->app->make(Factory::class);

        $socialite->extend(
            'eveonline',
            function (Container $app) use ($socialite) {
                $config = config('services.eveonline');

                return $socialite->buildProvider(Provider::class, $config);
            }
        );

        $this->mergeConfigFrom(__DIR__.'/../config/auth.permissions.php', 'auth.permissions');
        $this->mergeConfigFrom(__DIR__.'/../config/auth.updateJobs.php', 'seatplus.updateJobs');
        $this->mergeConfigFrom(__DIR__.'/../config/auth.services.php', 'services');

        config()->set('permission.models', [
            'permission' => Permission::class,
            'role' => Role::class,
        ]);

        $this->setUserModel();
    }

    private function addEventListeners(): void
    {
        resolve('events')->listen(SocialiteWasCalled::class, EveonlineExtendSocialite::class);
        resolve('events')->listen(RefreshTokenCreated::class, ReactOnFreshRefreshToken::class);
        resolve('events')->listen(EsiScopesChanged::class, ReactOnEsiScopesChanged::class);
        resolve('events')->listen(CharacterEnteredDoomheim::class, ReactOnCharacterEnteredDoomheim::class);
        resolve('events')->listen(CharacterFirstAffiliated::class, ReactOnCharacterFirstAffiliated::class);
    }

    private function setUserModel(): void
    {
        // Set the User Model
        resolve('config')->set('auth.providers.users.model', User::class);
    }
}
