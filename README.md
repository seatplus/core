# Seatplus Core

[![CI](https://github.com/seatplus/core/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/seatplus/core/actions/workflows/ci.yml)

Seatplus is a management platform for EVE Online corporations and alliances: character and
corporation data from ESI, access control, SSO scope compliance and recruitment. It runs on
Laravel, Inertia and Vue with PostgreSQL and Redis.

To run it on a server, follow [docs/installation.md](docs/installation.md).

## Structure

| Path | Content |
|------|---------|
| `modules/eveapi` | ESI queue jobs and Eloquent models for EVE data |
| `modules/auth` | EVE SSO, roles, permissions and scope compliance |
| `modules/web` | Controllers and services of the web interface |
| `resources/` | Vue frontend |
| `tests/Browser` | Browser tests against the assembled application |

Dependencies point one way: `web` uses `auth`, `auth` uses `eveapi`, never the reverse. The root
`composer.json` autoloads the modules and replaces their Packagist packages.

## Development

You need PHP 8.5 with the `pgsql`, `redis`, `pcntl`, `posix` and `sockets` extensions, Composer,
Node.js 22, PostgreSQL 17 and Redis 7.

```bash
composer install
npm ci
cp .env.example .env        # then set the EVE_* values
php artisan key:generate
php artisan migrate
npm run dev
```

Run the application and the queue worker in two more terminals:

```bash
php artisan serve
php artisan horizon
```

A database created before the 5.2 baseline cannot be migrated: `php artisan migrate` stops with
`Duplicate table: … already exists`. Recreate it. This deletes all its data:

```bash
php artisan migrate:fresh && php artisan permission:cache-reset
```

EVE SSO needs an application from <https://developers.eveonline.com>. Its callback URL is
`EVE_CALLBACK_URL`.

## Tests

The suites use the databases `<DB_DATABASE>_web_test`, `<DB_DATABASE>_auth_test`,
`<DB_DATABASE>_eveapi_test` and `<DB_DATABASE>_test`. Create them once. The tests wipe their
database, so they refuse to run if its name does not end in `_test`.

```bash
composer test                 # lint, types, type coverage, rector, all suites
scripts/test.sh suite web     # one suite: web, auth, eveapi or core
scripts/test.sh lines auth    # line coverage of auth or eveapi, needs pcov or Xdebug
```

The browser tests need a frontend build and Chromium. Screenshots land in
`tests/Browser/Screenshots/`.

```bash
npm run playwright:install    # once
php artisan wayfinder:generate && npm run build
composer browser              # or browser:debug to watch it
```

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for the rules on migrations, commits and pull requests.
