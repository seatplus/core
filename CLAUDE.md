# CLAUDE.md

Rules for working in this repository. Laravel Boost generates the block at the bottom: don't
edit it, and don't run `boost:install` or `boost:update` without approval. Never write the
block's opening tag in this part, because Boost replaces everything from its first occurrence.
Where the two disagree, this part wins. The block is wrong on these points:

- Tests are Pest 5, not PHPUnit classes. Never convert them.
- Tailwind is v4.

## What this project is

**Seatplus Core** is an EVE Online management platform on Laravel 13, PHP 8.5, PostgreSQL
and Redis. It is one application with three modules and a strict one-way dependency chain:

```
esi-client, esi-schema (Packagist) ← eveapi ← auth ← web
```

| Path | Content |
|------|---------|
| `modules/eveapi` | ESI queue jobs, Eloquent models for EVE data, Horizon |
| `modules/auth` | EVE SSO, roles, affiliations, permissions, SSO scope compliance |
| `modules/web` | Inertia controllers and services, recruitment |
| `resources/` | The Vue frontend of `web` |
| `tests/Browser` | Browser tests against the assembled app |

A lower module never imports from a higher one, and eveapi and auth must work without web.
A feature that belongs in auth or eveapi does not go into web for convenience.

The root `composer.json` autoloads the modules and `replace`s their packages. Each module keeps
its own `composer.json`, because the modules are also published as separate packages: change a
constraint in both places (`vendor/bin/monorepo-builder validate` compares them).

## Hard limits (no exceptions without explicit approval)

- Never merge PRs, and never create tags or releases.
- Never add or change dependencies (composer, npm).
- Never create new top-level directories.
- Never create documentation files unless requested by name and path.
- Never delete or weaken a test.

## Workflow

- Follow [CONTRIBUTING.md](CONTRIBUTING.md) for commits, PRs, migrations and post-upgrade tasks. Never commit to `main` directly.
- CI (`.github/workflows/ci.yml`) calls the same composer scripts and Pest commands, so a check that passes locally is the check CI runs. The job `ci` fails unless every other check passed. Pull requests that do not target `main` skip the image and split jobs if they change nothing that affects them.
- Activate the matching skill in `.claude/skills/` and use Boost `search-docs` before changing code.

## Code

- Follow the Spatie guidelines (skill `spatie-laravel-php`). New PHP files have no license header.
- Comments are at most one line and explain *why*, never *what*. This also holds for YAML, Dockerfiles and Bash. Use PHPDoc only for types PHPStan needs.
- Much code uses snake_case local variables. Follow the file you are in; do not mass-reformat.
- Vue props and payload keys stay snake_case, because they mirror the database columns.
- Declare the type arguments of generic return types, e.g. `@return MorphMany<Contact, $this>`. Without them other modules only see `Model`.
- Before you write a migration, read the [rules](CONTRIBUTING.md#migrations): database only, no `down()`, never edit a released one. Until the first 5.2 tag, schema changes go into the baseline file of the table; from then on, pre-releases included, each is a new migration (enforced by `scripts/check-released-migrations.sh`).
- Never put tokens or secrets in logs, plaintext cache or test output.

## Configuration

- `EVE_CLIENT_ID`, `EVE_CLIENT_SECRET` and `EVE_CALLBACK_URL` hold the EVE SSO credentials.
- `TRUSTED_PROXIES` lists the reverse proxies whose `X-Forwarded-*` headers count: IPs and subnets, `private_ranges`, or `*`. Without it no proxy is trusted, and a wrong value stops the boot.

## Commands

```bash
composer test                             # lint, types, type coverage, rector, all suites
vendor/bin/pest --testsuite=auth          # one suite: web, auth, eveapi or core (the default)
vendor/bin/pest --testsuite=auth --filter "x"   # one test, a file path works too
vendor/bin/pest --testsuite=auth --parallel --processes=4   # as composer and CI run it; every process gets its own database
vendor/bin/pest --testsuite=auth --profile      # the ten slowest tests; --dirty, --retry and --bail work too
composer test:coverage                    # 100% line coverage of auth and eveapi, needs pcov or Xdebug
composer browser                          # browser tests, need `npm run build` first
composer test:plugin                      # example plugin in a throwaway copy, see docs/plugins.md
composer lint                             # fix the code style
php artisan wayfinder:generate            # after route changes, and before `npm run build`
```

## Testing

- Run the changed test first, then the suite of the module.
- PHPStan, Pint, Rector and 100% type coverage must stay green; auth and eveapi also need 100% line coverage.
- The suites need PostgreSQL (`seatplus`/`secret` at 127.0.0.1:5432) and Redis (127.0.0.1:6379).
- `LazilyRefreshDatabase` runs `migrate:fresh`, so `TestDatabaseGuard` aborts unless the database name ends in `_test`. Never bypass it. `tests/TestEnvironment.php` derives `<DB_DATABASE>_test`. To run two suites of a worktree at once, set `DB_DATABASE` for each, e.g. to `<DB_DATABASE>_web_test`.
- Each module has its own Testbench `TestCase` and helpers in `tests/Pest.php`. The root `tests/Pest.php` loads all of them, so a helper name must be unique. The `phpunit.xml` of a module serves its published package and the coverage gate.
- Run one suite per process: Laravel migrates only once per process, and every module has its own tables.
- Queues are faked: assert that jobs are dispatched, don't execute them.
- Fake boundaries (`Bus::fake()`, `Http::fake()`, `$this->mock()`), never with Mockery `overload:`. It replaces the class for every later test in the process, and `@runInSeparateProcess` has no effect on Pest closures.

## eveapi

Read `modules/eveapi/ARCHITECTURE.md` before changing jobs, rate limits or schedules.

- An ESI job extends `EsiJob`, names its esi-schema class in `OPERATION_CLASS`, and implements `tags()` and `executeJob(EsiClient $esi)`. Copy `CharacterInfoJob`. Authenticated endpoints also override `getRefreshToken()`.
- `OPERATION_CLASS` carries scope, rate limit, cache age and required roles; never repeat them in the job.
- Skip the write on `$response->isCachedLoad`, with several pages only if all of them were cached. See Decision 13 in `ARCHITECTURE.md` for follow-up jobs.
- Get access tokens from `AccessTokenProvider::get()`, never inside a transaction: a rollback would lose a rotated refresh token. Read scopes with `hasScope()` or `withScope()`, never from a JWT.
- `EsiJob` wraps `executeJob()` in a transaction. Jobs that load many pages opt out with `wrapExecuteJobInTransaction()` and wrap only the final write.
- Jobs have no attempt limit (`$tries = 0`), but stop after 3 real exceptions or 30 minutes after their first start. A rate-limit `release()` is flow control, not a failure.

## auth

All security and permission logic lives here. When behaviour is unclear, `modules/auth/tests/` decides.

- **Characters:** a `User` owns many characters, and a character belongs to exactly one user. Permission and compliance checks use all of them, not just the main character.
- **Roles** extend Spatie's `Role` with a `RoleType`. Use the concrete service (`AutomaticRoleService`, …). `handleMembers()` syncs members, then revokes and grants the Spatie role.

| Type | Membership |
|------|------------|
| `automatic` | assigned to users with characters in configured corporations or alliances |
| `on-request` | the user applies, a moderator decides |
| `manual` | an admin adds and removes users |
| `opt-in` | users who meet the criteria join themselves |

- **Membership status:** `active`, `pending` (waits for approval) or `inactive` (user lacks SSO scopes and loses the role).
- **Affiliations** define which entities a role covers, not who has it: `(allowed ∪ inverse) ∖ forbidden`. `inverse` means everyone except these. Corporations and alliances include their members. `AffiliationResolver` computes this in SQL.
- **Permissions:** `CanUserService::check()` removes the ids the user owns, then those covered by in-game corporation roles, then those covered by permissions. Any id left means denied. `superuser` passes everything. The user's roles, corporation roles and character ids are cached for 5 minutes, so invalidate `userPermissionCacheKey()` when they change. Affiliations are resolved live.
- **Compliance:** `IsUserCompliantService` checks that every character has all required scopes. `BuildScopesArrayService` collects them from global, corporation, alliance and application `SsoScopes`.

## web

- Limit queries to what the user may see with `GetAffiliatedIds` (`constrainToAffiliated()`, …). It composes subqueries; don't load the ids into PHP.
- Inject `EsiClient` into services; never resolve it from the container (guarded by `EsiClientInjectionTest`).
- Import URLs from Wayfinder (`@/actions/…`, `@/routes/…`). The files are generated and gitignored. Ziggy and axios are gone; use `useHttp` for the few JSON endpoints, and never call it inside `watchEffect`, which would track its state.
- Long lists use `<InfiniteScroll>` with `Inertia::scroll(fn () => …->paginate(pageName: …))`, one prop and `pageName` per entity.
- Deferred props need a loading state. Lists that a page renders once per character or corporation load after it: `DeferredScrollProp` in PHP, `DeferredContent.vue` around the list.
- `app.js` sets the default layout only when `layout === undefined`. A page opts out with `layout: null`.
- **Recruitment:** an `Enlistment` opens a corporation for applications and holds its watchlist (systems, regions, types, groups, categories) and review rounds. An `Application` belongs to a `User` (whole account) or a `CharacterInfo`. Recruiters can impersonate only the user of an open account-wide application.
- **Member compliance** needs the permission `view member compliance` or the in-game `Director` role; `member compliance: review user` opens the characters of a single user.

## Working in Orca (multi-agent, optional)

[Orca](https://www.onorca.dev) runs several coding agents in parallel, each in its
own git worktree. All modules and the frontend live in this repo, so one worktree of
core covers every kind of work; `npm run dev` serves the worktree it runs in. Only
`esi-client` and `esi-schema` are separate repos.

**Per-worktree state.** Each worktree owns its `vendor`, `node_modules`,
`public/build` and `.env`. In the sandbox `scripts/orca-vm/workspace-setup.sh`
installs them, starts one shared Postgres and Redis, creates the databases
`seatplus_<slug>`, `seatplus_<slug>_test` and `seatplus_<slug>_<module>_test`, and
writes the database and the Redis/Horizon prefixes into `.env`. Outside the sandbox
it does nothing: run `composer install` / `npm ci` and edit `.env` yourself.
All worktrees share that Redis, so nothing may run `FLUSHDB` or `FLUSHALL`: `cache:clear` and
`seatplus:cache:clear` (a full reset, including queued jobs) delete only keys under the worktree's prefixes, and each test suite uses its database name as prefix.

**Skills.** The shared skills live in `.claude/skills/`. To use them in the esi-client and
esi-schema repos too, install the subset at the **user level** on the
host running Orca (`~/.claude/skills/`) — that reaches every project regardless of
where Orca puts the worktree. (Committing per-repo symlinks is fragile: they break
in Orca-managed worktrees outside `/workspace`.)

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

The Laravel Boost guidelines are specifically curated by Laravel maintainers for this application. These guidelines should be followed closely to ensure the best experience when building Laravel applications.

## Foundational Context

This application is a Laravel application and its main Laravel ecosystems package & versions are below. You are an expert with them all. Ensure you abide by these specific packages & versions.

- php - 8.5
- inertiajs/inertia-laravel (INERTIA_LARAVEL) - v3
- laravel/framework (LARAVEL) - v13
- laravel/horizon (HORIZON) - v5
- laravel/prompts (PROMPTS) - v0
- laravel/socialite (SOCIALITE) - v5
- laravel/wayfinder (WAYFINDER) - v0
- laravel/boost (BOOST) - v2
- laravel/mcp (MCP) - v0
- phpunit/phpunit (PHPUNIT) - v11
- @inertiajs/vue3 (INERTIA_VUE) - v3
- vue (VUE) - v3
- eslint (ESLINT) - v9
- tailwindcss (TAILWINDCSS) - v3

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If the user doesn't see a frontend change reflected in the UI, it could mean they need to run `npm run build`, `npm run dev`, or `composer run dev`. Ask them.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

## Replies

- Be concise in your explanations - focus on what's important rather than explaining obvious details.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Always use `search-docs` before making code changes. Do not skip this step. It returns version-specific docs based on installed packages automatically.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== inertia-laravel/core rules ===

# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/Pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- ALWAYS use `search-docs` tool for version-specific Inertia documentation and updated code examples.
- IMPORTANT: Activate `inertia-vue-development` when working with Inertia Vue client-side patterns.

# Inertia v3

- Use all Inertia features from v1, v2, and v3. Check the documentation before making changes to ensure the correct approach.
- New v3 features: standalone HTTP requests (`useHttp` hook), optimistic updates with automatic rollback, layout props (`useLayoutProps` hook), instant visits, simplified SSR via `@inertiajs/vite` plugin, custom exception handling for error pages.
- Carried over from v2: deferred props, infinite scroll, merging props, polling, prefetching, once props, flash data.
- When using deferred props, add an empty state with a pulsing or animated skeleton.
- Axios has been removed. Use the built-in XHR client with interceptors, or install Axios separately if needed.
- `Inertia::lazy()` / `LazyProp` has been removed. Use `Inertia::optional()` instead.
- Prop types (`Inertia::optional()`, `Inertia::defer()`, `Inertia::merge()`) work inside nested arrays with dot-notation paths.
- SSR works automatically in Vite dev mode with `@inertiajs/vite` - no separate Node.js server needed during development.
- Event renames: `invalid` is now `httpException`, `exception` is now `networkError`.
- `router.cancel()` replaced by `router.cancelAll()`.
- The `future` configuration namespace has been removed - all v2 future options are now always enabled.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

## Vite Error

- If you receive an "Illuminate\Foundation\ViteException: Unable to locate file in Vite manifest" error, you can run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

=== wayfinder/core rules ===

# Laravel Wayfinder

Use Wayfinder to generate TypeScript functions for Laravel routes. Import from `@/actions/` (controllers) or `@/routes/` (named routes).

=== phpunit/core rules ===

# PHPUnit

- This application uses PHPUnit for testing. All tests must be written as PHPUnit classes. Use `php artisan make:test --phpunit {name}` to create a new test.
- If you see a test using "Pest", convert it to PHPUnit.
- Every time a test has been updated, run that singular test.
- When the tests relating to your feature are passing, ask the user if they would like to also run the entire test suite to make sure everything is still passing.
- Tests should cover all happy paths, failure paths, and edge cases.
- You must not remove any tests or test files from the tests directory without approval. These are not temporary or helper files; these are core to the application.

## Running Tests

- Run the minimal number of tests, using an appropriate filter, before finalizing.
- To run all tests: `php artisan test --compact`.
- To run all tests in a file: `php artisan test --compact tests/Feature/ExampleTest.php`.
- To filter on a particular test name: `php artisan test --compact --filter=testName` (recommended after making a change to a related file).

=== inertia-vue/core rules ===

# Inertia + Vue

Vue components must have a single root element.
- IMPORTANT: Activate `inertia-vue-development` when working with Inertia Vue client-side patterns.

=== spatie/guidelines-skills rules ===

# Project Coding Guidelines

- This codebase follows Spatie's coding guidelines.
- Always activate the `spatie-laravel-php` skill when writing, editing, reviewing, or formatting Laravel or PHP code.
- Always activate the `spatie-javascript` skill when writing, editing, reviewing, or formatting JavaScript or TypeScript code.
- Always activate the `spatie-version-control` skill when creating commits, branches, or managing Git operations.
- Always activate the `spatie-security` skill when configuring security, reviewing authentication, or setting up servers and databases.

</laravel-boost-guidelines>
