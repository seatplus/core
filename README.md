# Seatplus Core

This is the core package of Seatplus. It contains the basic functionality of the Seatplus ecosystem.

At its core it uses the Laravel framework.

These are the adaptions to the Laravel framework required for Seatplus.

## Adaptions

* Trusted proxies are set to `*` in `bootstrap/app.php` (`->withMiddleware(... trustProxies(at: '*'))`) to allow for reverse proxying.
* `config/logging.php` is modified to use the `daily` driver for `LOG_CHANNEL`.

## Structure

`modules/eveapi`, `modules/auth` and `modules/web` are part of this repo. The root
`composer.json` autoloads them and replaces their Packagist packages. The frontend lives
in `resources/`.

## Tests

```bash
composer test                 # lint, types, type coverage, rector, all suites
scripts/test.sh suite web     # one suite: web, auth, eveapi or core
```

Tests refresh their database, so they refuse to run unless its name ends in `_test`.
`scripts/test.sh` derives the name from `DB_DATABASE`, for example `seatplus_web_test`.

## Browser tests

End-to-end browser tests (Pest 5 + `pest-plugin-browser`, headless Chromium via
Playwright) run against the fully assembled core app.

```bash
composer browser         # headless
composer browser:debug   # headed, with debug output
```

Prerequisites: built frontend assets (`npm run build`) and the Playwright browser
binaries. Screenshots from a run land in `tests/Browser/Screenshots/`.
