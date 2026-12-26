# CLAUDE.md — seatplus/eveapi

Module-specific guidance. The root `CLAUDE.md` is the source of truth.

## What this is
**eveapi** — the ESI data layer: queued jobs that fetch EVE data, the Eloquent
models they populate, and Horizon config. It sits in the middle of the one-way
chain `esi-client → eveapi → auth → web` and may import from `esi-client` /
`esi-schema` but **never** from `auth` / `web`.

See **`ARCHITECTURE.md`** for the full job/DB-transaction rationale.

## ESI job pattern (quick reference)
Jobs extend `EsiJob` and declare a single `OPERATION_CLASS` (an esi-schema
operation class that carries the endpoint metadata). Override `tags()` and
`executeJob(EsiClient $esi)`; the base wraps a DB transaction. Retry model:
`$tries = 0` + `$maxExceptions = 3` + `retryUntil() = now()+30m` — rate-limit
`release()`s are flow control, not failures.

## Testing
```bash
scripts/test.sh suite eveapi --filter "test name"   # from the repo root
```

Requires **PHP 8.5** (`require.php` is `^8.5`) and runs Pest 5 / PHPUnit 13.

`tests/Pest.php` forces `pest-plugin-type-coverage` onto pokio's sync runtime. Leave
it: its forked workers corrupt the plugin's shared cache into invalid PHP, and the
corruption is sticky because the plugin `include`s that file. See the comment there.

## Code style
Spatie PHP guidelines / PSR-12; new PHP files omit the license header (match the
newest sibling files). No `dd()`/`dump()` in committed code.

Every generic return type must declare its type arguments — `@return MorphMany<Contact,
$this>`, not a bare `: MorphMany`. Without them consumers see `Model`, which is what
broke seatplus/web twice. `phpstan.neon.dist` registers `MissingMethodReturnTypehintRule`
on top of level 4 to enforce it; see ARCHITECTURE.md, Decision 11.
