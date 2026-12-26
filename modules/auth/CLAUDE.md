# CLAUDE.md — seatplus/auth

Module-specific guidance. The root `CLAUDE.md` is the source of truth.

## What this is
**auth** — the security core of seatplus: EVE OAuth (SSO), the
role/affiliation/permission system, and SSO scope compliance. All security and
permission logic lives here, with full test + 100% type coverage and PHPStan.
It's third in the one-way chain `esi-client → eveapi → auth → web`; it may import
from `eveapi`/`esi-client` but **never** from `web`.

**When behaviour is unclear, `tests/` is authoritative** — prefer reading a test
over guessing.

## Domain quick map
- **Roles** extend Spatie's `Role` with a `RoleType` (`automatic` / `on-request` /
  `manual` / `opt-in`); use the concrete service (`AutomaticRoleService`, …), not
  the abstract base. `handleMembers()` re-syncs membership.
- **Affiliations** are polymorphic with an `AffiliationType` (`allowed` /
  `inverse` / `forbidden`, forbidden always wins); `RoleAffiliatedIdsService`
  resolves `(allowed ∪ inverse) ∖ forbidden`.
- **Permissions** — `CanUserService::check(...)` runs a pipeline over EVE entity
  IDs; `superuser` bypasses; permissions cached per user 5 min.
- **Compliance** — `IsUserCompliantService` checks every owned character has all
  required scopes; non-compliant memberships flip to `INACTIVE`.

## Testing
```bash
scripts/test.sh suite auth --filter "test name"   # from the repo root
```

`tests/Architecture/ArchitectureTest.php` asserts no `dd()`/`dump()` — keep it
passing.

## Code style
Spatie PHP guidelines / PSR-12; new PHP files omit the license header (match the
newest sibling files).
