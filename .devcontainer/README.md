# Dev container — seatplus-core

A **backend-only** dev container for the seatplus monorepo (PHP 8.5 CLI). It runs the
Laravel backend, package test suites, Horizon, and the scheduler. The **frontend (Vite/npm)
runs natively on the Mac (Herd)** — do *not* run `npm`/`vite` in here (it would hit the Mac's
`node_modules` over the bind mount and throw ESM "wrong platform" errors). PostgreSQL and Redis
are the host's Herd services, reached over `host.docker.internal`.

## What runs automatically

- **`postCreateCommand`** (first create only): `composer install` + create `.env` and an app
  key if missing. `vendor/` is shared via the bind mount, so that's all the backend needs.
- **`postStartCommand`** (every start): `bash .devcontainer/dev-services.sh` — launches the
  dev-services supervisor (below).

## The permanent worker (Horizon + scheduler)

`.devcontainer/dev-services.sh` is a small bash supervisor. It keeps two long-running services
alive, re-checking every `SUPERVISE_INTERVAL` seconds (default 10) and restarting either if it
dies:

- `php artisan horizon` — the queue worker
- `php artisan schedule:work` — the task scheduler

Logs: `storage/logs/{supervisor,horizon,schedule}.log`.

### Restart it to pick up code changes

Queue workers hold your code in memory, so after editing backend/package code you must restart
them or the change won't take effect:

```bash
bash .devcontainer/dev-services.sh restart
```

`restart` stops the supervisor, gracefully `horizon:terminate`s, kills the scheduler, waits, then
relaunches both with the new code. Other subcommands:

```bash
bash .devcontainer/dev-services.sh stop     # stop supervisor + both services
bash .devcontainer/dev-services.sh start    # start supervisor (idempotent; the default)
```

## Rebuilding the container

After changing `.devcontainer/` (Dockerfile, `devcontainer.json`, this supervisor), the running
container must be **rebuilt** — Claude Code, running inside the locked container, cannot update it:

- **PhpStorm:** View → Tool Windows → **Services** → right-click the container → **Rebuild Container**.
- **CLI:** `devcontainer rebuild`.

Named volumes (`seatplus-claude-home`, `seatplus-jetbrains-cache`, `seatplus-jetbrains-data`)
persist Claude auth/memory and PhpStorm indexes across rebuilds, so you won't re-login or re-index.

## Running tests

The container sets `DB_DATABASE=seatplus`, the **dev** database. `scripts/test.sh` derives the
test databases from it (`seatplus_test`, `seatplus_<module>_test`; create them once), and the
suites abort before any query unless the database name ends in `_test`.

```bash
scripts/test.sh suite eveapi   # or auth, web, core
```

## Connection summary

| Service   | Host                     | Port | Notes                              |
|-----------|--------------------------|------|------------------------------------|
| PostgreSQL| `host.docker.internal`   | 5432 | dev DB `seatplus` / user `seatplus`|
| Redis     | `host.docker.internal`   | 6379 | queues + cache                     |

Only `/workspace` is mounted; host home, SSH keys, and 1Password are not accessible from here.
