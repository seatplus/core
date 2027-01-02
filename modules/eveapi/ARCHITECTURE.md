# Architecture & Design Decisions — seatplus/eveapi

This document records the key design decisions made for `seatplus/eveapi`, with context, rationale, alternatives considered, and consequences. It is intended for contributors and for AI agents working in this repository.

---

## Decision 1 — `EsiJob` as the single abstract base for all ESI leaf jobs

### Context
Earlier iterations had ad-hoc job classes each implementing their own HTTP calls, token refreshing, error handling, and retry logic. Every job duplicated the same boilerplate. Changing how rate-limiting worked meant touching every job class.

### Decision
All ESI leaf jobs extend `EsiJob`. Leaf jobs implement exactly three things:

1. `protected const string OPERATION_CLASS` — which esi-schema resource class to call
2. `public function tags(): array` — unique identity and Horizon display label
3. `public function executeJob(EsiClient $esi): void` — the actual DB write logic

For authenticated endpoints, they additionally override:

4. `public function getRefreshToken(): RefreshToken` — returns the character's token

Everything else — auth, token refresh, rate-limit middleware, exception handling, DB transaction wrapping — lives in `EsiJob::handle()` and is inherited.

```php
// Minimal public job:
final class CharacterInfoJob extends EsiJob
{
    protected const string OPERATION_CLASS = GetCharactersCharacterId::class;

    public function __construct(public int $character_id) {}

    public function tags(): array
    {
        return ['character', 'info', "character_id:{$this->character_id}"];
    }

    public function executeJob(EsiClient $esi): void
    {
        $response = self::OPERATION_CLASS::execute($esi, $this->character_id);
        if ($response->isCachedLoad) {
            return;
        }
        CharacterInfo::updateOrCreate(['character_id' => $this->character_id], [...]);
    }
}

// Authenticated job additionally overrides:
public function getRefreshToken(): RefreshToken
{
    return RefreshToken::findOrFail($this->character_id);
}
```

### Rationale
- **Single place to change cross-cutting concerns** — rate-limiting, retry policy, error-limit handling all live in one class.
- **Leaf jobs stay small** — the only code in a leaf job is the domain logic: which ESI endpoint to call and how to persist the result.
- **`ShouldBeUnique` via `tags()`** — `uniqueId()` is derived from the tags, so uniqueness is declared once and reused. A job of a batch adds the batch ID: Laravel drops the next job of a chain if its lock is taken, and the batch would then never finish.

### Alternatives considered
- **Interface-based traits** (`HasPathValuesInterface`, `HasRequiredScopeInterface`, `HasQueryParametersInterface`, `HasRequestBodyInterface`) — this was the previous pattern. Each job mixed in traits that described its ESI call shape. Replaced because it spread concerns across traits, made PHPStan unhappy, and duplicated middleware setup in every job.
- **Keeping ad-hoc jobs** — rejected: impossible to add a feature (e.g. proactive rate-limit guard) without touching ~30 job classes.

### Consequences
- `BaseJobInterface::executeJob(): void` still exists but is superseded by `EsiJob::executeJob(EsiClient $esi): void`. The interface is kept for backward compatibility but all current jobs extend `EsiJob`.
- The `EsiJob::handle()` signature is injected by the container: `handle(EsiClient $esi, AccessTokenProvider $accessTokenProvider, InvalidTokenThrottleService $throttle)`.
- Retries are bounded on **two independent axes** (see Decision 4), not a single `$tries` cap: `$tries = 0` (no fixed attempt limit) + `$maxExceptions = 3` (only genuine, rethrown errors count) + `FailAfterDeadline` (30 minutes from the first start). Genuine errors back off `[1m, 5m, 10m]`; rate-limit `release()`s never consume the failure budget.

---

## Decision 2 — `OPERATION_CLASS` constant pattern (esi-schema static classes replace old HTTP traits)

### Context
The old pattern used constructor arguments (`method`, `endpoint`, `version`) to define the ESI call, combined with `HasPathValues`, `HasRequiredScope`, etc. traits. Metadata like rate-limit group or required scope had to be declared separately per job.

### Decision
Each job declares `protected const string OPERATION_CLASS = SomeEsiSchemaClass::class`. The esi-schema class (`seatplus/esi-schema`) is a generated static class for a single ESI endpoint:

```php
// From seatplus/esi-schema:
final class GetCharactersCharacterId
{
    public const ?string REQUIRED_SCOPE        = null;           // public endpoint
    public const ?string RATE_LIMIT_GROUP      = 'char-info';
    public const ?int    RATE_LIMIT_MAX_TOKENS = 1800;   // real per-endpoint quota (varies by group; e.g. char-wallet is 150)
    public const ?string RATE_LIMIT_WINDOW     = '15m';
    public const ?int    CACHE_AGE             = 3600;
    public const array   REQUIRED_ROLES        = [];
    public const bool    USES_CURSOR           = false;

    public static function execute(EsiTransportInterface $transport, int $characterId): EsiResult { ... }
}
```

The job calls it statically: `self::OPERATION_CLASS::execute($esi, $this->character_id)`.

`EsiJob` derives the rate-limit group automatically:
```php
public function rateLimitGroup(): string
{
    $op = static::OPERATION_CLASS;
    $group = defined("{$op}::RATE_LIMIT_GROUP") ? constant("{$op}::RATE_LIMIT_GROUP") : null;
    return is_string($group) && $group !== '' ? $group : 'global';
}
```

### Rationale
- **Zero duplication of endpoint metadata** — scope, rate-limit group, cache TTL are all in one generated class; the job just references it.
- **PHPStan sees return types** — `execute()` returns a typed `EsiResult`; property accesses like `$response->name` are statically known.
- **Adding a new endpoint** means creating a new job that references a new esi-schema class — no framework code changes.

### Alternatives considered
- **Keeping HTTP traits** — `HasPathValues`, `HasRequiredScope`, etc. were cleaner than raw constructor strings but still required each job to declare scope and endpoint shape independently. Rate-limit group was always manual.
- **Annotating jobs with attributes** — possible but requires runtime reflection at dispatch time; rejected in favour of compile-time constants.

### Consequences
- `seatplus/esi-schema` is a required dependency (pulled transitively; `^1.3` at time of writing).
- `EsiResult::$isCachedLoad` — if `true`, the ESI response came from RFC 7234 cache; its data is already in the database, so `executeJob` skips the write (see Decision 13).
- `EsiResult::$pages` — total pages for paginated endpoints; jobs loop `$page = 1; do { ... } while ($page++ < $response->pages)` and skip the write only if every page was cached.

---

## Decision 3 — `RecordingEsiClient` as a transparent decorator

### Context
`EsiJob::handle()` receives an `EsiClient` instance from the Laravel container. After each ESI call, the job needs to record `X-Ratelimit-Remaining` and `X-ESI-Error-Limit-Remain` into Redis so `EsiProactiveRateLimitMiddleware` can act on them before the next job runs. But leaf jobs must not know about rate-limit recording.

### Decision
`RecordingEsiClient` extends `EsiClient` and overrides `invoke()`:

```php
class RecordingEsiClient extends EsiClient
{
    public function setContext(string $group, ?int $characterId): void { ... }

    public function invoke(...): EsiRawResponse
    {
        $response = parent::invoke(...);
        EsiProactiveRateLimitMiddleware::recordResponse($response->rateLimitRemaining, $group, $charId);
        EsiProactiveRateLimitMiddleware::recordErrorLimitResponse($response->errorLimitRemaining, ...);
        return $response;
    }
}
```

`EveapiServiceProvider::register()` binds it:
```php
$this->app->bind(EsiClient::class, RecordingEsiClient::class);
```

`EsiJob::handle()` calls `$esi->setContext($this->rateLimitGroup(), $this->rateLimitCharacterId())` before `executeJob()`, so the correct `(group, characterId)` key is always in scope during the job's ESI calls.

### Rationale
- **Zero changes to leaf jobs** — they are type-hinted `EsiClient`; the container transparently injects `RecordingEsiClient`.
- **Decorator, not monkey-patch** — the parent's HTTP logic is unchanged; only the post-response recording is added.
- **Context set once per job** — `setContext()` is called in `EsiJob::handle()` before the abstract `executeJob()`, so all `invoke()` calls within a single job execution share the correct rate-limit key.

### Alternatives considered
- **Recording inside `EsiJob::handle()` by wrapping `executeJob()`** — requires inspecting the response object after the fact; not possible when `executeJob()` makes multiple paginated calls.
- **Static recording in esi-client itself** — would couple esi-client to a Redis dependency it doesn't need.

### Consequences
- In tests: `RecordingEsiClient` is not used; tests bind a mock `EsiClient` directly.
- `rateLimitGroup()` falls back to `'global'` if `OPERATION_CLASS` is unset or has no `RATE_LIMIT_GROUP` constant.
- `rateLimitCharacterId()` returns `null` for public (unauthenticated) endpoints; stored as `'public'` in Redis.

---

## Decision 4 — Two-tier rate limiting: proactive bucket-guard + reactive exception throttle

### Context
ESI uses a floating token bucket **per rate-limit group**, and the quota differs by group — e.g. `char-info` is large while `char-wallet` is only `150/15m`. The bucket refills continuously toward its cap. Burning the bucket with aggressive retries is worse than a brief delay.

> **Denominator must be the real quota.** An earlier version hardcoded `1800` as the limit for every group, so a `char-wallet` bucket at `147/150` (98% full — plenty) looked like `147/1800` (8% — under the 10% cutoff) and got throttled forever. Tier 1 now reads the **real static quota** from the endpoint's esi-schema class (`RATE_LIMIT_MAX_TOKENS` / `RATE_LIMIT_WINDOW`, threaded through `EsiJob::rateLimitMaxTokens()` / `rateLimitWindowSeconds()` → `RecordingEsiClient::setContext()`), falling back to the live `X-Ratelimit-Limit` header when the response carries one.

### Decision
Two middleware layers run on every `EsiJob`, after `FailAfterDeadline`. A job that overrides `middleware()` must keep `FailAfterDeadline` first (enforced by `FailAfterDeadlineTest`):

**Deadline — `FailAfterDeadline`** fails a job more than 30 minutes after its **first start**:
- Waiting for a worker before the first start does not count. A `release()` does not restart the deadline, so waiting after it counts.
- `RecordFirstJobStart` listens to `JobProcessing` and caches the first start per job UUID for one day. The first attempt overwrites it, because `queue:retry` keeps the UUID. Without an entry the job runs and the deadline starts again.
- A job that always runs into the worker timeout (15 minutes) ends here at its third start. Laravel counts timeouts towards `$maxExceptions`, but not a worker that was killed, e.g. for lack of memory.

**Tier 1 — `EsiProactiveRateLimitMiddleware`** (runs before the job executes):
- Reads `esi_ratelimit:{group}:{characterId}` from Redis, storing the real `limit`, `windowSeconds`, and a `recorded_at` timestamp alongside `remaining`.
- **Refill-aware:** ages the stored `remaining` forward by `(now − recorded_at) × refillRate` (integer-first math) before comparing, so a bucket that has refilled since the last call isn't treated as still-depleted.
- If the aged `remaining / limit < 10%`, releases the job for a *targeted* delay — just long enough to refill back above the cutoff — rather than a flat wait.
- Also reads `esi_errorlimit:global`; if `errorLimitRemaining < 10`, releases for `resetIn` seconds.

Because a `release()` is flow control (not a thrown exception) and `$maxExceptions` only counts rethrown errors, a proactively-throttled job **releases and retries freely until the bucket refills** (bounded by `FailAfterDeadline`), never dying with `MaxAttemptsExceeded` — which previously cancelled the web Update batch.

**Tier 2 — `ThrottlesExceptionsWithRedis(80, 5*60)`** (runs after, reactive):
- Handles **ESI outages only**: a 5xx answer or no answer at all. It logs the exception, releases the job for 5 minutes and lets `FailAfterDeadline` end the waiting, so the daily downtime does not produce failed jobs. Keyed by `'esiratelimit'` globally.
- Every other exception goes to the worker: three attempts (`$maxExceptions`, waits from `backoff()`), then the job fails **with its real message** in Horizon.
- Jobs run with `dispatchSync()` have no worker, so their errors are logged and not thrown at the caller.

```php
public function middleware(): array
{
    return [
        new FailAfterDeadline,
        new EsiProactiveRateLimitMiddleware,
        new ThrottlesExceptionsWithRedis(80, 5 * 60)
            ->by('esiratelimit')
            ->backoff(5)
            ->when(fn (Throwable $throwable): bool => $this->runsSynchronously() || $this->isOutage($throwable))
            ->report(),
    ];
}
```

### Rationale
- **Proactive is cheaper** — a 2-second `release()` costs nothing; a 429 deducts 5 tokens and triggers ESI's error-limit window.
- **Per-(group, characterId) key** — different characters on different rate-limit buckets don't block each other.
- **Error limit is global** — `X-ESI-Error-Limit-Remain` applies across all endpoints; tracked with a single Redis key.

### Alternatives considered
- **Only reactive throttling** — simpler, but burns tokens unnecessarily. Rejected after observing ESI 429 storms in production.
- **Laravel `RateLimited` middleware** — does not understand ESI's floating bucket model; cannot proactively check remaining tokens.

### Consequences
- `CharacterBatchJob` and `UpdateCorporation` have their own `RateLimitedWithRedis` middleware (1 batch per hour per character/corporation) — this is separate from the per-endpoint `EsiJob` rate limiting. Planned character updates skip it (see Decision 6).
- High-priority `CharacterBatchJob` dispatches (`queue = 'high'`) bypass the `character_batch` rate limiter via `Limit::none()`.

---

## Decision 5 — Access tokens in the cache, scopes in the database

### Context
Access tokens live for 20 minutes, and CCP may rotate the refresh token on every refresh. Many queued jobs start at once for the same character, so an expired token must cause one refresh, and a rotated refresh token must never get lost. Storing the access token in the database also stored a usable credential in every backup, and reading scopes meant parsing that JWT.

### Decision
- The access token lives only in the cache, encrypted, for `expires_in` minus 120 seconds. esi-client refuses a token with 60 seconds or less left.
- `refresh_tokens` holds the refresh token (`encrypted` cast) and the granted `scopes` (`jsonb` with a GIN index). `hasScope()` checks a loaded token, `withScope()` filters a query. No Seatplus code parses a JWT; an architecture test enforces this.

| Class | Responsibility |
|---|---|
| `AccessTokenProvider` | `get()` returns a usable access token and refreshes when needed; `deleteRejected()` deletes a grant that CCP rejected |
| `RefreshTokenGrantService` | `store()` saves the grant of an SSO login |
| `AccessTokenCache` | encrypted cache entries and the lock per character |

`get()` reads the cache, takes the lock, reads the cache again, reads the refresh token from the database, calls CCP, saves the rotated refresh token, verifies the access token and writes the cache, in this order.

The lock lasts 30 seconds and a caller waits up to 20 seconds for it. The two SSO requests of a refresh time out after 8 seconds each. The lock only prevents duplicate requests, and correctness does not depend on it:
- The rotated token is saved only if the row still holds the ciphertext that was sent. Ciphertext is unique per write, so a login or a delete in the meantime always wins.
- After each cache write the row is compared again. If the grant changed, the cache entry is dropped.

| Failure | Behaviour |
|---|---|
| Lock timeout in a job | the job is released for 10 seconds, which does not count as a failure |
| Lock timeout during a login | the grant is stored without the lock |
| No token, or a deleted one | `InvalidRefreshTokenException` without a request to CCP |
| `invalid_grant` | `InvalidRefreshTokenException`; after 5 failures within 5 minutes `EsiJob` deletes the token, if it is still the rejected one |
| Any other 4xx, 5xx or timeout | rethrown, the token stays; 4xx responses are logged with their OAuth error code |
| Access token cannot be verified | rethrown, the rotated refresh token is already saved |
| Cache write fails | reported, the caller still gets the access token |
| Cached value cannot be decrypted | treated as a cache miss |
| Refresh token cannot be decrypted (`APP_KEY` changed) | `UndecryptableRefreshTokenException`, the token stays, and the next login replaces it |

### Rationale
- **Only `invalid_grant` counts as invalid.** A wrong client secret answers 401 for every character, and would otherwise delete all tokens.
- **Verification after saving.** esi-client verifies the access token before it returns the response, so a failing JWKS request would lose the rotated refresh token. `DeferredAccessTokenVerification` postpones that check.
- **Scopes belong to the grant.** Only a login changes them. `EsiScopesChanged` fires when a login gains scopes, never on a refresh. Losing scopes leaves the permission cache alone, because it does not depend on them.

### Consequences
- `get()` must not run inside a database transaction, because a rollback would lose a rotated refresh token. `EsiJob::handle()` calls it before it opens the transaction.
- All containers must share the default cache store, so it falls back to `redis`.
- Clearing the cache costs one refresh per character.

---

## Decision 6 — `UpdateCharacter` spreads the character updates evenly over the hour

### Context
Every character is updated about once per hour. If all updates start together, they fill the queue and ESI's rate limits in bursts. Until 5.2.0-rc.4, each batch rescheduled itself and a run every 30 minutes started all stale characters at once.

### Decision
`UpdateCharacter` runs every minute and dispatches `CharacterBatchJob` for at most `ceil(characters / 60)` characters. It takes characters without any update first, then the ones with the oldest `batch_updates.started_at`. The last start must be at least 60 minutes ago, and no batch may be running.

`UpdateCharacter` writes `started_at` before it dispatches the job, and the job writes it again when it starts its batch. `CharacterBatchJob` is `ShouldBeUnique` keyed by `(character_id, queue)`, and it exits early if a batch of this character is still in flight.

### Rationale
- **The limit per run caps a backlog.** After an outage all characters are due, but they still start in groups of one sixtieth.
- **`started_at` is written at the selection.** With up to 60 characters there is one place per minute. A character whose job still waits in the queue, or fails before its batch starts, would otherwise be chosen every minute and block all others.
- **Only one planned run counts per minute** (rate limiter `planned_character_updates`). The scheduler keeps queueing runs while Horizon is down, and without the limiter they would start all characters at once afterwards.

### Alternatives considered
- **Self-rescheduling batches** — the previous pattern. The start times drift together, and a lost job ends the chain of its character.
- **Laravel scheduler per character** — one schedule entry per character would bloat the schedules table.

### Consequences
- The schedule of `UpdateCharacter` has to stay at `* * * * *`. A less frequent one updates too few characters.
- Planned updates skip the `character_batch` rate limiter, because a dropped job would cost the character its turn. High-priority batches (triggered by `ReactOnFreshRefreshToken` or manual refresh) use `queue = 'high'` and have no limit.
- `$reschedule` and `REFRESH_DELAY_MINUTES` remain only for the callbacks of batches that 5.2.0-rc.4 or older has started.
- `BatchStatistic` records duration for each batch; visible in the Horizon dashboard.
- `queue:prune-batches` runs daily to keep the `job_batches` table clean.
- `DeadBatchesService` handles batches that can no longer finish, because Redis lost their jobs or a failed job stopped a chain. Such a batch has no job left in Redis. Hourly, it releases the characters behind them after one hour, and keeps the batch for Horizon and `queue:retry-batch`. Daily, it prunes the batches after 48 hours.

---

## Decision 7 — DB-driven `Schedules` table for recurring jobs

### Context
Some jobs need to run on a fixed cron schedule (SDE import weekly, character affiliations every 5 minutes). Hard-coding these in `EveapiServiceProvider` makes it impossible to change cadence without a code deploy.

### Decision
A `Schedules` Eloquent model stores `(job, expression)` pairs. `EveapiServiceProvider::addSchedules()` reads all rows and registers them with the Laravel scheduler:

```php
Schedules::cursor()->each(fn (Schedules $entry) => $this->addSchedule($schedule, $entry));
```

`addSchedule()` reports and skips an entry whose job cannot be created or whose cron expression is invalid, so it cannot stop the other schedules.

Migrations seed the initial schedule entries (e.g. `SdeImportJob` weekly). They deliberately do **not** trigger the work itself, because a migration must not depend on Redis or Horizon. The first import is queued by the post-upgrade task `App\Upgrade\Tasks\ImportStaticData`, once per installation. `php artisan seatplus:sde-import` runs it by hand.

`SdeImportCommand` reads the static data from `sde.evetech.net`. It compares the version of each table with the last import and downloads only what changed; `--force` downloads everything. `SdeImportState` keeps the last import and the last failure in `global_settings`, because `seatplus:cache:clear` empties the cache.

A small number of schedules that must never be disabled are still hardcoded (e.g. `RefreshCharacterAffiliationsService` every 5 minutes, `horizon:snapshot` every 5 minutes, `horizon:terminate` hourly).

### Rationale
- **Operator-adjustable without code changes** — a site admin can change the SDE import window by updating a DB row.
- **Safe bootstrap** — the scheduler wraps the DB read in `try/catch`; if the `schedules` table doesn't exist yet (fresh install before migrations), it silently skips.

### Alternatives considered
- **All schedules hardcoded in the service provider** — simpler, but requires a deploy to change any schedule.
- **Config file** — config is static; doesn't allow runtime changes without a config:cache refresh.

### Consequences
- Jobs referenced in the `schedules` table must be resolvable classes. `class_exists($entry->job)` guards against orphaned rows after package updates.

---

## Decision 8 — Event-driven first-fetch on `RefreshTokenCreated`

### Context
When a user authenticates via EVE SSO for the first time, or adds a new character, their character data is not yet in the database. Waiting for the next scheduled `UpdateCharacter` pass could take a minute or more, and its jobs would wait behind all other updates.

### Decision
`EveapiServiceProvider` listens for `RefreshTokenCreated`:

```php
app('events')->listen(RefreshTokenCreated::class, ReactOnFreshRefreshToken::class);
```

`ReactOnFreshRefreshToken::handle()` immediately dispatches `UpdateCharacter` on the `high` queue, passing the new token:

```php
UpdateCharacter::dispatch($refresh_token)->onQueue('high');
```

`UpdateCharacter::updateSingleCharacter()` then dispatches a `CharacterBatchJob` on `high` for that specific character.

### Rationale
- **Instant first-load** — the character's data is available within seconds of login rather than minutes.
- **`high` queue** — ensures this flush doesn't queue behind hundreds of scheduled background updates.
- **Decoupled** — the auth layer (which fires the event) doesn't need to know about `CharacterBatchJob`.

### Alternatives considered
- **Dispatch in `CallbackController`** — couples the HTTP layer to the job dispatch. Using an event keeps the auth package ignorant of eveapi internals.
- **Polling from the UI** — poor UX; requires frontend changes.

### Consequences
- `RefreshTokenCreated` is fired when `RefreshTokenGrantService` creates the token of a new character. A later login that gains scopes, or restores a deleted token, fires `EsiScopesChanged` instead.
- High-priority `CharacterBatchJob` skips the `character_batch` rate limiter (`Limit::none()` when `queue = 'high'`).

---

## Decision 9 — User-Agent chaining via `EsiConfiguration` singleton

### Context
CCP requires EVE application User-Agents to include a contact email or URL. `seatplus/esi-client` sets the base User-Agent in `EsiConfiguration`. As `seatplus/eveapi` sits on top, it should append its own identity without overwriting esi-client's string.

### Decision
`EveapiServiceProvider::boot()` appends to the singleton:

```php
$version = SeatplusVersion::current();
EsiConfiguration::getInstance()->http_user_agent .= " seatplus/eveapi/{$version} +https://github.com/seatplus/eveapi";
```

The final User-Agent on outbound ESI requests becomes:
```
seatplus/esi-client/{version} seatplus/eveapi/{version} +https://github.com/seatplus/eveapi
```

Higher-layer packages (`auth`, `web`) can append further if needed.

### Rationale
- **CCP compliance** — ESI Terms of Service require a meaningful User-Agent; the URL provides a point of contact.
- **Layered identity** — each package in the stack appends its own segment; the full string shows exactly which package combination is in use.
- **Singleton mutation** — `EsiConfiguration` is a singleton; mutating it in `boot()` affects all subsequent Guzzle requests without requiring any changes to esi-client.

### Alternatives considered
- **Config value** — would require app-level config changes on every version bump; not suitable for a library.
- **Override entirely in eveapi** — would lose esi-client's identity from the User-Agent string.

### Consequences
- Boot order matters: esi-client's service provider must boot before eveapi's. Laravel's package auto-discovery handles this correctly.
- In the monorepo Composer reports no version for the replaced `seatplus/eveapi`, so `SeatplusVersion` uses the version of `seatplus/core`; without either it falls back to `'dev'`.

---

## Decision 10 — Watchlist contracts as marker interfaces, enforced by an architecture test

### Context
`Asset`, `Contract` and `Location` expose watchlist filters as local query scopes — `filterByTypeIds` / `filterByGroupIds` / `filterByCategoryIds` and `filterByRegionIds` / `filterBySystemIds`. Consumers call them on a builder (`Asset::query()->filterByTypeIds([1])`) and branch on the marker interfaces (`seatplus/web`'s `TypeWatchListScope` narrows a `Builder|TypeWatchListInterface` union; `LocationWatchListScope` uses `instanceof`).

Until #723 both interfaces declared the scopes as public methods. Three facts make that impossible to keep:

1. Laravel documents local scopes as `protected` + `#[Scope]`, which is what these models do.
2. PHP rejects non-public interface methods outright — *"Access type for interface method must be public"*.
3. Larastan projects a `#[Scope]` method onto the query builder **only when it is non-public** (`vendor/larastan/larastan/src/Methods/BuilderHelper.php`, the `! $methodReflection->isPublic() && $hasScopeAttribute` gate).

So an interface declaring these scopes forces them public, which is precisely the shape Larastan skips. Every `Model::query()->filterByTypeIds(…)` in a consuming package then fails analysis — the root cause of the five `ignoreErrors` entries `seatplus/web` carried.

### Decision
`TypeWatchListInterface` and `LocationWatchListInterface` are **empty marker interfaces**. The scopes stay `protected #[Scope]` on the models. The obligation to implement them is enforced by `tests/Architecture/WatchListContractTest.php`, which discovers every concrete implementor by scanning `src/Models` and asserts, per required method, that it exists, is **non-public**, and carries **`#[Scope]`**.

### Rationale
- **The methods are never called through the interface.** Not once in the project's history — every receiver is an `Eloquent\Builder`, reached via Laravel's scope forwarding. Declaring them on the interface published a signature nobody invoked through it.
- **Discovery beats declaration for the actual goal.** The goal is that a *future* model implementing the marker also provides the filters. A scan-based test delivers that with nothing to remember; the author cannot forget to opt in.
- **The two properties consumers depend on are exactly the ones PHP cannot guarantee.** Widening `protected` to `public` is legal inheritance, and silently un-resolves the scopes for every consumer. Only a test can guard that.
- **Empty marker interfaces are idiomatic Laravel** — ~15% of interfaces in the dependency tree declare no methods (`ShouldQueue`, `ShouldBeUnique`, and `Illuminate\Contracts\Database\Eloquent\Builder`, whose docblock reads "This interface is intentionally empty and exists to improve IDE support").

### Alternatives considered
- **Keep the public methods on the interface** — reintroduces #723 by construction.
- **A trait of `abstract protected` declarations** (shipped briefly in `f6841fa`, then removed). PHP does enforce existence and signature at class load, but it does not achieve the goal: nothing forces a future model to `use` the trait. It also has no precedent — of 368 traits in `vendor/`, none consist solely of abstract declarations — and it reverses `719d602`, which deleted exactly such a trait (`HasWatchlist`) in favour of an interface.
- **Classic `scopeFilterBy*Ids()` public methods.** Would work, since Larastan's `scope*` branch has no visibility check, and would allow a real public interface contract. Rejected: `rector-laravel` ships `ScopeNamedClassMethodToScopeAttributedClassMethodRector` to migrate `public function scopeActive` → `#[Scope] protected function active`, so this moves against the ecosystem; no interface in `vendor/` declares a `scope*` method; and it would leave these five inconsistent with the other 16 `#[Scope]` methods here.
- **A `WatchListFilter` query object** with real public methods — fully sidesteps the visibility problem, but breaks every consumer call site for no benefit to this contract.
- **Removing the marker interfaces entirely.** Consumers can detect the capability without them: `Model::hasNamedScope('filterByTypeIds')` returns `true` for a `protected #[Scope]` method (`Illuminate/Database/Eloquent/Model.php`, via `isScopeMethodWithAttribute()`), and the change in `seatplus/web` is roughly fifteen lines across two guards and one type hint. Rejected because it deletes the contract's anchor — with no marker there is nothing for the architecture test to discover, so the test goes too — and because it turns *declared* capability into *accidental* capability: `hasNamedScope()` answers "does this method exist", not "is this model meant to participate". A future model carrying two of the three filters would then silently drop the third in front of users (these scopes feed asset listings via `->tap()`) instead of failing CI. Laravel makes the same trade deliberately, shipping `ShouldQueue` rather than checking `method_exists($job, 'handle')`.
- **Shipping a PHPStan extension** so consumers resolve public `#[Scope]` methods — needs reimplementing Larastan's builder internals against a private API, and only helps consumers who install it.

### Consequences
- Adding a watchlist-filterable model means implementing the marker **and** the scopes; the architecture test names any method you miss.
- The test asserts its discovered implementor set is non-empty — a broken scan fails rather than passing vacuously.
- `larastan`'s `NoPublicModelScopeAndAccessorRule` (`checkModelMethodVisibility`, default `false`) agrees with this shape, so enabling it later would not conflict.
- Consumers keep using the interfaces for `instanceof` and union narrowing; that role is unchanged.

---

## Decision 11 — Every generic return type declares its type arguments, enforced by one PHPStan rule

### Context
`CharacterInfo::contacts(): MorphMany` with no `@return` tag is valid PHP and analyses clean at level 4, but a consumer reading `$character->contacts->first()->contact_id` gets *"Access to an undefined property `Illuminate\Database\Eloquent\Model::$contact_id`"* — with no type arguments, `MorphMany`'s `TRelatedModel` falls back to its bound, `Model`. That is #723 and #725: four declarations were fixed by hand in 5.1.1, nine more were reported a release later, and a sweep of `src` found **99** relation methods in the same state plus **46** other generic returns (`Builder`, `Collection`, `Attribute`, `EsiResult`, `Factory`). Fixing the reported ones by hand is what produced the second report.

### Decision
Every method whose return type is a generic class declares its type arguments, and the `phpstan.neon.dist` in the root of seatplus/core registers exactly one extra rule to keep it that way:

```neon
rules:
    - PHPStan\Rules\Methods\MissingMethodReturnTypehintRule
```

The rule fires the `missingType.generics` error at level 5, which applies to all modules and their tests. Its identifier `missingType.iterableValue` is a level-6 concern that is not adopted and is ignored. All 145 findings are annotated, so the rule ships with **no per-site exceptions** — a new untyped relation fails `composer test:types` naming the method.

`TDeclaringModel` is always `$this`. `MorphTo` — the polymorphic parent — is `MorphTo<Model, $this>`, matching what `HasRelationships::morphTo()` itself returns.

### Rationale
- **The check already exists upstream; only its level is wrong for us.** Registering the one rule beats reimplementing it: level 6 would also demand ~250 unrelated missing typehints (mostly `array` value types in migrations) and drag in level 5's argument checks, and a hand-written architecture test would re-derive by regex what PHPStan derives from the type system.
- **A gate with no exceptions is the only kind that survives.** This is the third issue from the same omission; the exception list is where the next one would hide. That is why the 46 non-relation returns were annotated rather than filtered out of the rule.
- **Registering rules under `rules:` is the documented extension point**, used by `phpstan/phpstan-phpunit` and `phpstan/phpstan-deprecation-rules`, both already installed here. The class is not `@api`, so a rename in a future PHPStan release breaks the config *loudly* (invalid configuration, not a silent pass).
- **Failure mode is verified, not assumed.** Deleting one `@return` reproduces `missingType.generics` on that method and fails the run.

### Alternatives considered
- **Fix only the nine relations in the issue.** Exactly what 5.1.1 did for the previous four; the residue is why #725 exists.
- **Raise the whole project to level 6.** 245 errors, most of them unrelated to consumer-visible types, and it silently bundles level 5. Worth doing on its own terms, not as the vehicle for this fix.
- **A second config at level 6 scoped to `src/Models`,** run as a second `test:types` step. Covers models only — `Builder`/`Collection`/`EsiResult` returns in `Jobs` and `Services` are equally consumer-visible — and doubles the analysis config.
- **An architecture test in the style of Decision 10.** That pattern is right when PHP itself cannot express the contract and no analyser rule exists (widening `protected` to `public`). Here the analyser has the rule and reads the real type system; a docblock regex would not know that `MorphOne<Location, covariant Model>` is satisfied but `MorphOne<Location, Model>` is not.
- **Unions for `MorphTo`** (`MorphTo<Station|Structure, $this>`). More precise, but `morphTo()` returns `MorphTo<Model, $this>` and the template is invariant, so narrowing needs a suppression at every site — and there is no morph map, so the closed set is an assumption about the data, not a fact about the schema.

### Consequences
- `LocatableInterface::location()` and `::system()` are declared `MorphOne<Location, covariant Model>` / `BelongsTo<System, covariant Model>`. An interface cannot spell this any other way: `TDeclaringModel` is invariant and satisfiable only by `$this`, and `$this` inside a non-`Model` interface is not a `Model` (`generics.notSubtype`), while a concrete or templated declaring model is rejected in the implementors (`return.type`, *"template type TDeclaringModel … is not covariant"*). All four shapes were tried. The projection keeps the interface's methods declared — so consumers type-hinting `LocatableInterface` keep resolving them — and is Laravel's own idiom: `Eloquent\Scope::apply()` takes `Builder<covariant TModel>`, and `HasRelationships::through()` takes `HasMany<TIntermediateModel, covariant $this>`.
- The abstract ESI bases (`ContactBaseJob::fetchPage()`, `ContractItemsBase::fetchItems()`, `WalletJournalBase::fetchPage()`, `WalletTransactionBase::fetchTransactions()`) declare `EsiResult<covariant array<object>>` for the same reason; each leaf job declares the concrete response DTO its `OPERATION_CLASS` returns.
- Watchlist and other `#[Scope]` methods now declare `@param Builder<TheModel> $query` alongside the return. The parameter tag is not optional: without it the incoming builder is `Builder<Model>`, and returning it as `Builder<TheModel>` is a variance error inside the method.
- Cache-backed `Collection` returns (`CacheCharacterAffiliationIdsService`) declare the type the writer puts in; `Cache::get()` is `mixed`, so this is a claim the analyser accepts rather than verifies.

---

## Decision 12 — `LocationFactory` draws `location_id` from a process-wide counter, not from `fake()`

### Context
`Location` is one of the models whose primary key is a real EVE id: `protected $primaryKey = 'location_id'`, table `universe_locations`, column `$table->bigInteger('location_id')->primary()`, model marked `#[WithoutIncrementing]`. The factory generated that key with `fake()->numberBetween(0, 10000)`, so every `Location::factory()` was a draw against every row already in the table, and a repeat is a hard `universe_locations_pkey` violation rather than a retry.

That is not a theoretical flake. `seatplus/web`'s browser test *"merges the next locations page in on scroll"* creates 20 locations in a single test to fill more than one paginator page; the birthday probability for 20 draws out of 10 001 is ~1.9%, and rows surviving from earlier tests in the same database push it well past that. Across web's last 23 completed `Browser (vs core)` runs, 4 failed this way — ~17%, including one on `5.x`. Because web's dependabot workflow arms GitHub auto-merge, and auto-merge never re-runs a check that already failed, one collision leaves a PR armed-but-`BLOCKED` with no notification; web #1714 and #1718 stalled exactly like that during a 5.1.0 release (#728).

### Decision
`LocationFactory` hands out ids from a **`private static int` counter on the factory class**, based at `30_000_000` and incremented once per generated model:

```php
private const int LOCATION_ID_BASE = 30_000_000;

private static int $nextLocationId = self::LOCATION_ID_BASE;

public function definition()
{
    return ['location_id' => self::$nextLocationId++];
}
```

`withStation()` is unchanged: it overrides `location_id` with `Station::factory()`, and the counter merely advances an extra step when it does.

`tests/Unit/Factories/LocationFactoryTest.php` pins all four properties this relies on — 500 generated ids are distinct, a second batch never reuses a persisted id, the ids stay below `StationResolver::MIN_STATION_ID`, and `withStation()` still takes its id from the station.

### Rationale
- **A counter is the only option that is blind-safe against rows it cannot see.** Uniqueness has to hold against the table, not against one generator's memory. A counter that only ever moves forward cannot re-emit a value it already emitted, whatever is stored.
- **`fake()->unique()` would have fixed the reported test and left the class of failure open.** Its memory lives on the `Faker\Generator`, and the generator does not survive a test: `DatabaseServiceProvider::registerFakerGenerator()` calls `static::$fakers[$locale]->unique(true)` on *every* container resolution, and the `fake()` helper binds its own `Faker\Generator:<locale>` singleton into an application that Testbench rebuilds per test. Verified rather than assumed: drawing `numberBetween(7, 7)` twice inside one test throws `OverflowException`, and the next test draws `7` again. So `unique()` protects a single test's 20 locations and nothing beyond it — while the issue's own diagnosis is that leftover rows are what push the rate from 1.9% to 17%.
- **`unique()` on the *old* range would also have started throwing.** `UniqueGenerator::__call` gives up after `maxRetries` (10 000) and throws `OverflowException`; against a 10 001-wide range that arrives quickly. Making `unique()` safe therefore means widening the range too — i.e. doing the harder half of the work and still keeping a random draw.
- **Laravel's `Sequence` is the wrong tool here despite the name.** `Sequence::__invoke()` returns `$this->sequence[$this->index % $this->count]` — it cycles a fixed list — and it is attached as *state to one factory instance*, so `$index` restarts at 0 for every `Location::factory()` call. It is built for "alternate these N values across a `count()`", not for "never repeat".
- **`30_000_000` is chosen, not arbitrary.** Both resolvers branch on the id itself: `StationResolver::isPotentialStation()` is `> 60_000_000 && < 64_000_000`, `StructureResolver::isPotentialStructure()` is `>= 100_000_000`. The previous 0–10 000 default sat outside both, so a default-constructed `Location` was neither a station nor a structure, and 64 call sites across two repositories were written against that. `30_000_000` is EVE's solar-system id space — a legitimate location id, still outside both bands — so the semantics 28 sites here and 36 in `seatplus/web` depend on are preserved, while the old value (which lived in the *type* id band) was never realistic in the first place.
- **The ecosystem offers no factory precedent either way.** There are no `database/factories` directories anywhere in `vendor/`; Laravel's own answer to "a primary key that must not repeat" is the database sequence behind `$table->id()`, which a model with a natural EVE key and `#[WithoutIncrementing]` cannot use. A process-local counter is the nearest available equivalent.

### Alternatives considered
- **A wider random range** (`60_000_000`+ or `1_000_000_000_000`+, as sketched in #728). Lowers the probability without ending the class of failure, and both candidate bands reclassify every default location as a potential station or structure for the resolvers.
- **A wide range plus `fake()->unique()`.** Removes intra-test collisions only, for the reasons measured above, and inherits the same reclassification problem.
- **`Illuminate\...\Factories\Sequence`** — cycles a fixed list per factory instance; see rationale.
- **A database sequence / dropping `#[WithoutIncrementing]`.** `location_id` is a real EVE id supplied by ESI, not an application-assigned surrogate. Letting Postgres allocate it in tests would diverge from production behaviour and would not survive `Location::firstOrCreate(['location_id' => $esiId])`.
- **`max(location_id) + 1` from the table.** Database-aware and correct, but a query per generated model, and it still races when two rows are built before either is inserted.
- **Leaving the factory alone and pinning ids at each of web's call sites.** Fixes the four known failures and leaves the trap armed for the next test that creates locations in bulk; it also pushes a `seatplus/eveapi` defect onto its consumer.

### Consequences
- Location ids are now stable and increasing within a process, which makes failure output readable, and they no longer vary run to run — but they are *not* reproducible from a faker seed. Nothing in either suite seeds faker for locations.
- The counter never resets, including under `LazilyRefreshDatabase`, which is what makes it safe: a rolled-back test still consumes ids. There are 2 000 000 ids inside the solar-system band and 30 000 000 before the station range begins; the whole suite creates a few hundred.
- The other factories that filled a key with a plain random number use the same idea through the trait `SequentialKey`. Each has its own base, so unrelated rows of two tables do not share an id by chance.
- The counter is per PHP process. CI shards with `pest --shard=n/3`, each shard a separate job with its own Postgres service, so shards never share a table. A future move to `--parallel` against one shared database would need the worker token folded into the base.
- Two latent collisions in `seatplus/web` close as a side effect: its `ManualLocationFactory` still draws `location_id` from the same `0–10000` range, which could previously coincide with a factory-built `Location`. No change is required there — `manual_locations` has its own `$table->id()` and `location_id` is a plain column — but the range is worth widening on its own terms.

---

## Decision 13 — ESI responses are cached once their job is done

### Context
Most ESI responses do not change between two runs. Jobs skip a cached response, so "cached" has to mean "already in the database".

### Decision
`EsiCacheMiddleware` keeps responses in the cache store `file`. `EsiJob::handle()` runs the job inside `ProcessedResponseStorage::storeWhenProcessed()`, which holds the responses back and stores them only after the job has finished and its transaction is committed.

| Case | Result |
|------|--------|
| Exception, `release()` or `fail()` | nothing is stored, the next attempt fetches every page again |
| Request outside a job, such as in the web interface | reads the cache, never stores |
| Job run with `dispatchSync()` | reads the cache, never stores |
| 304, or 5xx with `stale-if-error` | counts as cached |

- `EsiCacheStrategy` removes the access token and the remaining limits before an entry is stored.
- `seatplus:upgrade` empties the store, because a new version may import more fields. Horizon is stopped at that time.
- `./seatplus.sh restore` empties it through `seatplus:cache:clear`, because the restored database is older than the cache.

### Consequences
- Entries with an ETag never expire. Code that deletes imported rows must not rely on the next run to bring them back.
- Follow-up jobs for missing data must be repeated by `MaintenanceJob`, or run on a cached response too, as in `CharacterContractsJob`, `CorporationBalanceJob` and `ContactBaseJob`.
- A job that only updates a row written by another job must check on a cached response that the row has the data, as `MailBodyJob` does.
- An asset belongs to one row, so the old response of a previous owner can take it over and delete it later. `CharacterAssetJob` therefore also compares the number of rows.
