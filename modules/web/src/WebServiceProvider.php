<?php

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

namespace Seatplus\Web;

use Composer\InstalledVersions;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Support\Collection;
use Illuminate\Support\ServiceProvider;
use Illuminate\Translation\Translator;
use Illuminate\View\FileViewFinder;
use Inertia\ExceptionResponse;
use Inertia\Inertia;
use Seatplus\Web\Console\Commands\AssignSuperuser;
use Seatplus\Web\Console\Commands\CheckTranslationKeys;
use Seatplus\Web\Console\Commands\EraseUserCommand;
use Seatplus\Web\Contracts\WebJobsRepository;
use Seatplus\Web\Http\Middleware\Authenticate;
use Seatplus\Web\Http\Middleware\EndDecidedImpersonation;
use Seatplus\Web\Http\Middleware\HandleInertiaRequests;
use Seatplus\Web\Http\Middleware\RefuseSsoWhileImpersonating;
use Seatplus\Web\Http\Middleware\SetLocale;
use Seatplus\Web\Services\Plugins\InstalledPlugins;
use Seatplus\Web\Services\Plugins\Plugin;
use Seatplus\Web\Services\Plugins\PluginRegistry;
use Seatplus\Web\Services\Sidebar\Sidebar;
use Seatplus\Web\Support\ErrorPageLocale;
use Spatie\Permission\Middleware\PermissionMiddleware;

class WebServiceProvider extends ServiceProvider
{
    /**
     * Register bindings in the container.
     */
    public function boot(): void
    {
        // Add routes
        $this->loadRoutesFrom(__DIR__.'/../routes/routes.php');

        // Add views
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'web');

        // Default the Inertia root view to this package's blade at the provider
        // level (belt-and-suspenders alongside HandleInertiaRequests::rootView()).
        Inertia::setRootView('web::app');

        // Add Migrations
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations/');

        // Add translations
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'web');
        $this->loadJsonTranslationsFrom(__DIR__.'/../resources/lang');
        // Laravel ships its validation messages in English only.
        $this->callAfterResolving('translator', fn (Translator $translator) => $translator->addPath(__DIR__.'/../resources/framework-lang'));

        // Add Middlewares
        $this->addMiddleware();

        // Add commands
        $this->addCommands();

        AboutCommand::add('Seatplus Plugins', fn (): array => InstalledPlugins::all()
            ->mapWithKeys(fn (Plugin $plugin) => [$plugin->name => "{$plugin->displayName} {$plugin->version}"])
            ->whenEmpty(fn (Collection $plugins) => $plugins->put('Installed', 'none'))
            ->all());

        // Register Inertia error page handler.
        //
        // Inertia v3 removed the v2 modal overlay for non-Inertia responses, so we must
        // render Error.vue for Inertia navigation requests (X-Inertia header) in all envs.
        //
        // For initial page loads (no X-Inertia header) in local+debug mode we return null,
        // which lets Laravel's Ignition page render for 500/503 — useful for development.
        // In production, all 4xx/5xx render Error.vue.
        Inertia::handleExceptionsUsing(function (ExceptionResponse $response) {
            $code = $response->statusCode();

            if (! in_array($code, [403, 404, 500, 503])) {
                return;
            }

            // Allow Ignition to handle 500/503 on initial page loads in local debug mode.
            $isInertiaRequest = $response->request->hasHeader('X-Inertia');
            if (! $isInertiaRequest && app()->isLocal() && config('app.debug') && in_array($code, [500, 503])) {
                return;
            }

            ErrorPageLocale::set($response->request, $code);

            return $response
                // Without an own value, the shared props would query a database that may be down.
                ->render('Error', ['status' => $code, 'user' => '', 'sidebar' => []])
                ->rootView('web::app')
                ->withSharedData()
                ->usingMiddleware(HandleInertiaRequests::class);
        });
    }

    public function register(): void
    {
        $this->mergeConfigurations();

        $this->app->singleton(WebJobsRepository::class);
        $this->app->singleton(Sidebar::class);
        $this->app->singleton(PluginRegistry::class);

        $this->app->extend('inertia.view-finder', function (FileViewFinder $finder): FileViewFinder {
            InstalledPlugins::all()->each(fn (Plugin $plugin) => $finder->addNamespace(
                $plugin->name,
                InstalledVersions::getInstallPath($plugin->name).'/resources/js/Pages',
            ));

            return $finder;
        });
    }

    private function addMiddleware(): void
    {
        $router = $this->app['router'];

        /*
         * Authenticate checks that the session is authenticated,
         * if it is not, user is redirected to login-page
         */
        $router->aliasMiddleware('auth', Authenticate::class);

        /*
         * Append our web-group middleware through the HTTP kernel rather than the
         * router. The kernel's constructor runs syncMiddlewareToRouter(), which
         * *replaces* the router's group definitions with the kernel's own
         * $middlewareGroups — so anything pushed straight onto the router
         * ($router->pushMiddlewareToGroup) is lost whenever the kernel is resolved
         * after this provider boots. Under normal FPM the kernel is built first
         * (public/index.php) so a router push survives; but Pest's in-process
         * browser server resolves the kernel lazily *after* boot, wiping it and
         * leaving Inertia shared props unshared (renders a blank #app). Appending
         * via the kernel mutates $middlewareGroups itself, so it persists across
         * every re-sync. Order matters: SetLocale sets the locale that
         * HandleInertiaRequests then shares.
         */
        $kernel = $this->app->make(HttpKernel::class);
        $kernel->appendMiddlewareToGroup('web', SetLocale::class);
        $kernel->appendMiddlewareToGroup('web', HandleInertiaRequests::class);
        $kernel->appendMiddlewareToGroup('web', EndDecidedImpersonation::class);
        $kernel->appendMiddlewareToGroup('web', RefuseSsoWhileImpersonating::class);

        // Add acl-permission Middelware
        $router->aliasMiddleware('permission', PermissionMiddleware::class);
    }

    private function mergeConfigurations(): void
    {
        $this->mergeConfigFrom(
            __DIR__.'/../config/web.config.php',
            'web.config'
        );

        $this->mergeConfigFrom(
            __DIR__.'/../config/web.permissions.php',
            'web.permissions'
        );

        $this->mergeConfigFrom(
            __DIR__.'/../config/web.settings.php',
            'web.settings'
        );

        $this->mergeConfigFrom(
            __DIR__.'/../config/web.cronExpressions.php',
            'web.cronExpressions'
        );

        $this->mergeConfigFrom(
            __DIR__.'/../config/web.images.php',
            'web.images'
        );
    }

    private function addCommands(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                AssignSuperuser::class,
                CheckTranslationKeys::class,
                EraseUserCommand::class,
            ]);
        }
    }
}
