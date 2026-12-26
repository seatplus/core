# CLAUDE.md — seatplus/web

Module-specific guidance. The root `CLAUDE.md` is the source of truth. The frontend lives
in the root `resources/`, the browser tests in the root `tests/Browser/`.

## Testing
```bash
scripts/test.sh suite web --filter "test name"   # from the repo root
```

## Conventions
Follow the frontend rules in core's `CLAUDE.md` (Inertia v3, Wayfinder, Tailwind
v4, native-fetch `http.js` over axios/Ziggy). New PHP files omit the license
header (match the newest sibling files). See `docs/ROADMAP.md` for in-flight
migrations.

## Migrations are forward-only — do **not** write `down()`
No `seatplus/*` package believes in rollbacks. Nothing written since early 2022
ships a `down()`, and nothing new should: `migrate:rollback` is not a supported
recovery path anywhere in the stack. Recovery is roll-forward — a new migration
that fixes the schema — or restore from backup.

So: new migrations implement `up()` only. Don't "fix" an existing migration by
adding a `down()`, and don't flag a missing one in review. The pre-2022 `down()`
methods still lying around (e.g. `2021_02_14_193606_create_manual_locations.php`)
are historical, not a pattern to copy.

## The whole suite shares one process — no Mockery `overload:` mocks
`phpunit.xml` sets `processIsolation="false"`, so every test runs in the same PHP
process. `Mockery::mock('overload:'.Foo::class)` works by defining a class alias:
it needs `Foo` unloaded, and once installed it replaces `Foo` for the rest of the
run. Any other test that uses the real `Foo` then fails — and with
`executionOrder="random"`, which of the two reports it varies, so it reads like a
flake when it is deterministic (this is what #1683 was).

Fake the boundary instead of replacing the class: `Bus::fake()`, `Event::fake()`,
`Http::fake()`, or `test()->mock()` on a container-resolved dependency.
`tests/Architecture/MockeryOverloadTest.php` fails the build if an `overload:`
mock reappears anywhere under `tests/`. Same reasoning applies to
`@runInSeparateProcess` — Pest never applies it to a `it()`/`test()` closure
(PHPUnit reads annotations off methods), so it is a comment, not isolation.

## Shipping work: branch → commit → PR is the default
Finished work lands as a **pull request against `main`**, not as uncommitted files
in the worktree. Once a change is complete and verified, commit it on a topic
branch, push, and open the PR with `gh pr create` — no need to ask first. Never commit
to `main` directly.
