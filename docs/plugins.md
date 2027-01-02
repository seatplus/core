# Writing a plugin

A Seatplus plugin is a Composer package. It is installed when the application image is built, never at runtime.
This page builds one complete plugin. CI installs the same files and tests them, see `tests/Fixtures/example-plugin`.

## The contract

These parts stay stable for all 5.x releases:

- the package type `seatplus-plugin`
- the keys `display-name`, `docs` and `uninstall-command` in `extra.seatplus`
- page names of the form `vendor/package::Page`
- `Seatplus\Web\Services\Plugins\SeatplusPlugin` and its methods
- `Seatplus\Web\Services\Plugins\PluginRegistry::register()` and `all()`
- `Seatplus\Web\Services\Sidebar\Sidebar::add()` with its parameter names
- `Seatplus\Web\Services\Plugins\InstalledPlugins::all()` and the public properties of `Plugin`
- the middleware `auth` and `permission:<name>`
- the default layout around a page

Everything else is internal and can change in any release. This includes the models, the config
files and everything below `@/`, such as `PageHeader` and `useTranslations` in the example. Build your plugin against every minor release before you support it.

## Package

`composer.json`:

```json
{
    "name": "acme/example-plugin",
    "description": "Example plugin for Seatplus",
    "license": "MIT",
    "type": "seatplus-plugin",
    "require": {
        "php": "^8.5",
        "seatplus/web": "^5.4"
    },
    "autoload": {
        "psr-4": {
            "Acme\\ExamplePlugin\\": "src/"
        }
    },
    "extra": {
        "laravel": {
            "providers": [
                "Acme\\ExamplePlugin\\ExamplePluginServiceProvider"
            ]
        },
        "seatplus": {
            "display-name": "Example Plugin",
            "docs": "https://example.com/docs",
            "uninstall-command": "example-plugin:uninstall"
        }
    }
}
```

All three keys in `extra.seatplus` are optional. `php artisan about` lists the installed plugins.

## Plugin class

The plugin class tells Seatplus what the plugin adds. Only `package()` is required.

`src/ExamplePlugin.php`:

```php
<?php

namespace Acme\ExamplePlugin;

use Acme\ExamplePlugin\Jobs\LogGreeting;
use Seatplus\Web\Services\Plugins\SeatplusPlugin;
use Seatplus\Web\Services\Sidebar\Sidebar;

class ExamplePlugin extends SeatplusPlugin
{
    public function package(): string
    {
        return 'acme/example-plugin';
    }

    public function permissions(): array
    {
        return ['view example plugin'];
    }

    public function sidebar(Sidebar $sidebar): void
    {
        $sidebar->add(
            category: 'corporation',
            name: 'Example',
            route: 'example-plugin.index',
            icon: 'PuzzlePieceIcon',
            permission: 'view example plugin',
        );
    }

    public function scheduledJobs(): array
    {
        return [LogGreeting::class];
    }
}
```

| Method | Meaning |
|--------|---------|
| `package()` | The Composer package name |
| `permissions()` | The permissions that an administrator can grant in the control groups, as strings or string-backed enum cases |
| `sidebar()` | Adds the sidebar entries |
| `scheduledJobs()` | The job classes that an administrator can schedule |

These methods must not query the database, because Seatplus also boots without one, e.g. while the image is built.

Register the class in the service provider.

`src/ExamplePluginServiceProvider.php`:

```php
<?php

namespace Acme\ExamplePlugin;

use Acme\ExamplePlugin\Console\Uninstall;
use Illuminate\Support\ServiceProvider;
use Seatplus\Web\Services\Plugins\PluginRegistry;

class ExamplePluginServiceProvider extends ServiceProvider
{
    public function boot(PluginRegistry $plugins): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->loadJsonTranslationsFrom(__DIR__.'/../resources/lang');
        $this->commands([Uninstall::class]);

        $plugins->register(new ExamplePlugin);
    }
}
```

Register only in `boot()`. Plugins are loaded before Seatplus, so a plugin registered in `register()` is lost without an error.

### Permissions

A permission is stored in the database only after an administrator has granted it in a control group. Check it with `can()`
or the middleware `permission:<name>`, which deny access until then. `hasPermissionTo()` throws an exception instead.

The control groups list your permissions under the `display-name` of the plugin, or under its package name without one.
A permission that Seatplus or another plugin already lists stays in that group.

### Sidebar

`sidebar()` receives the sidebar that all plugins share. You can also inject `Sidebar` into `boot()` and call `add()` there.
An instance that you create with `new` has no effect.

| Parameter | Meaning |
|-----------|---------|
| `category` | An existing category (`home`, `character`, `corporation`, `Careers`, `Personnel`, `Access Control`, `settings`) or a new one. Upper and lower case do not matter. |
| `name` | The label |
| `route` | The name of a route without required parameters. It identifies the entry. |
| `icon` | A component name from [Heroicons](https://heroicons.com) (24px, outline), e.g. `MoonIcon` |
| `permission` | Optional. Several permissions are separated by <code>&#124;</code>, and one of them is enough. |
| `characterRole` | Optional. An in-game corporation role that also shows the entry. Directors match every role. |

- An entry without `permission` and `characterRole` is visible to every user. Superusers see all entries.
- New entries follow the existing ones. Plugins cannot replace or remove entries.
- A route that is already in the sidebar throws an exception. In production it is reported, and the first entry stays.
- The route is resolved when the sidebar is rendered. If it does not exist, the page fails. In production the error is
  reported, and only this entry is missing.
- Merging into the config key `package.sidebar`, as plugins for 4.x did, has no effect.

### Scheduled jobs

`scheduledJobs()` only offers a job, it does not schedule it. An administrator with `superuser` opens
**Server Settings → Schedules → Create schedule** and picks the job and the interval.

`src/Jobs/LogGreeting.php`:

```php
<?php

namespace Acme\ExamplePlugin\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class LogGreeting implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        Log::info('Hello from the plugin');
    }
}
```

- The job implements `ShouldQueue`.
- Its constructor has no required arguments, because the scheduler creates the job with `new`. If the job
  cannot be created, the error is reported in the log every minute and only this schedule does not run.
- Horizon only works on the queues `high`, `default` and `low`. A job on any other queue never runs.
- A schedule stays in the database when the plugin is removed. It does nothing then, but it would run again after a later
  installation. The [uninstall command](#uninstall-command) therefore deletes it.

### Other plugins

A plugin class can implement interfaces of other plugins. This is how a plugin finds all plugins that implement its
interface `Tribe`:

```php
$plugins->all()->whereInstanceOf(Tribe::class);
```

`$plugins` is the `PluginRegistry`. Read it after the boot, e.g. in a controller or job, because other plugins may register
later than yours.

## Routes

**The sidebar only hides links. Every route needs its own authorisation:**

`routes/web.php`:

```php
<?php

use Acme\ExamplePlugin\Http\Controllers\ExampleController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'permission:view example plugin'])
    ->get('example-plugin', ExampleController::class)
    ->name('example-plugin.index');
```

`src/Http/Controllers/ExampleController.php`:

```php
<?php

namespace Acme\ExamplePlugin\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class ExampleController
{
    public function __invoke(): Response
    {
        return Inertia::render('acme/example-plugin::Example/Index', ['greeting' => __('Hello from the plugin')]);
    }
}
```

## Pages

`acme/example-plugin::Example/Index` is the file `resources/js/Pages/Example/Index.vue` of the package
`acme/example-plugin`.

- The part before `::` is the Composer package name, always in lower case.
- The part after `::` is the path below `resources/js/Pages` without `.vue`. It is case-sensitive and consists of letters,
  digits, `-`, `_` and `/`.
- An unknown or invalid name throws an error in the browser console, and the page does not open.
- A name without `::` always means a page of Seatplus, so a plugin cannot replace one.

`resources/js/Pages/Example/Index.vue`:

```vue
<template>
  <div class="p-[37px]">
    <PageHeader>Example Plugin</PageHeader>
    <p>{{ greeting }}</p>
    <p>{{ trans_choice(':count fleet|:count fleets', 2) }}</p>
  </div>
</template>

<script setup>
import PageHeader from '@/Shared/Layout/PageHeader.vue';
import { useTranslations } from '@/composables/useTranslations';

const { trans_choice } = useTranslations();

defineProps({
    greeting: {
        type: String,
        required: true,
    },
});
</script>
```

Pages get the default layout with the sidebar unless they declare their own `layout`. Tailwind scans all `.vue` and `.js`
files below `resources/js`. A plugin can only use the npm packages that Seatplus ships.

Pages are compiled into the frontend build. Run `npm run build` after you install or update a plugin.

### Colours and dark mode

Every user chooses between light, dark and system in the user settings, so a page must be readable in both modes. Use the
colour tokens of Seatplus instead of fixed colours such as `bg-white` or `text-gray-900`. They change with the mode:

| Class | Use |
|-------|-----|
| `bg-surface`, `bg-surface-raised`, `bg-surface-overlay` | page, cards, dialogs and menus |
| `text-content`, `text-content-secondary`, `text-content-muted` | text, from strong to quiet |
| `border-line`, `border-line-strong` | separators, borders of form fields |
| `text-accent`, `bg-accent-solid` with `text-solid-content` | links, primary buttons |
| `bg-warning-surface` with `text-warning-content` | notices, also with `danger` and `success` |

`resources/css/app.css` of Seatplus lists all tokens. Tailwind's `dark:` variant works too. A page with fixed light
backgrounds needs fixed text colours as well, because the inherited text colour is light in dark mode. The same holds for
its form fields: Seatplus gives them a dark background in dark mode, so set both colours on the field itself.

## Texts and languages

Write every text in English and translate it with JSON files. The English text is the key, and `loadJsonTranslationsFrom()`
in the service provider registers the directory.

`resources/lang/de.json`:

```json
{
    "Hello from the plugin": "Hallo vom Plugin",
    ":count fleet|:count fleets": ":count Flotte|:count Flotten"
}
```

- In PHP use `__()` and `trans_choice()`, in Vue `trans()` and `trans_choice()` of `useTranslations()`. Both take values
  for placeholders such as `:name` as an array or object. `:count` is filled in by itself.
- A text without an entry is shown in English.
- All plugins and Seatplus share the texts of a language. If two files contain the same text, only one translation is used,
  so do not translate a text differently from Seatplus.
- In Vue the plural follows the rule of English and German. For other languages, state the numbers in the text:
  `{0,1} :count flotte|[2,*] :count flottes`.
- A file for another language, e.g. `fr.json`, adds this language to the user settings. Texts of Seatplus stay English
  there. Relative times do too, but numbers follow the language.
- Reload the page after you change a JSON file. The browser keeps the texts of a language while the app is open.

## Migrations

The example has no tables. If your plugin needs some, load its migrations in `boot()` with
`$this->loadMigrationsFrom(__DIR__.'/../database/migrations')`.

- Migrations are forward-only: write `up()`, never `down()`.
- Use the query builder and no model classes, because a model can change after the migration was written.

## Uninstall command

Name a command in `uninstall-command` that removes the data of the plugin. The operator runs it before the package is
removed. If the plugin has migrations, also drop its tables and delete its rows in `migrations`, otherwise a later
installation skips them.

`src/Console/Uninstall.php`:

```php
<?php

namespace Acme\ExamplePlugin\Console;

use Acme\ExamplePlugin\Jobs\LogGreeting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

class Uninstall extends Command
{
    protected $signature = 'example-plugin:uninstall';

    protected $description = 'Remove the data of the example plugin';

    public function handle(PermissionRegistrar $permissions): int
    {
        DB::table('permissions')->where('name', 'view example plugin')->delete();
        $permissions->forgetCachedPermissions();
        DB::table('schedules')->where('job', LogGreeting::class)->delete();

        return self::SUCCESS;
    }
}
```

## Privacy

If your plugin stores data about players, describe in its README which data, why, and how an operator can delete it. Seatplus
does not know your tables, and `seatplus:user:erase` does not delete from them. The operator adds your description to the
privacy page.

## Testing

`assertInertia` knows the page names of installed plugins and checks that a file exists. It is less strict than the
browser, which only opens `.vue` files and rejects dots in the name:

```php
$this->get('/example-plugin')->assertInertia(fn ($page) => $page->component('acme/example-plugin::Example/Index'));
```

Do not set `inertia.pages.ensure_pages_exist` to `true` in production. The image contains the compiled pages, not the
sources of Seatplus, so every page would fail.
