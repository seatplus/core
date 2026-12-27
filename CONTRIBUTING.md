# Contributing

Set up your environment as described in the [README](README.md#development). The rules for code and tests are in
[CLAUDE.md](CLAUDE.md), and they apply to people too. Plugins have [their own guide](docs/plugins.md).

## Migrations

Each module has one set of baseline migrations, named `0001_01_01_*`, that creates the schema of 5.2.

- **Until the first 5.2 tag**, change the schema in the baseline file of its table and recreate your database with
  `php artisan migrate:fresh && php artisan permission:cache-reset`.
- **From that tag on**, every change is a new migration in the lowest module that needs it. Create it with
  `php artisan make:migration <name> --path=modules/<module>/database/migrations`.

1. **A migration needs only the database.** Use `Schema`, `Blueprint`, `DB` and plain PHP, and write class names as
   strings. Models, jobs, Artisan, `config()` and other application code change later, but the migration has to keep
   working.
2. **Write `up()`, never `down()`.** Recovery is a new migration or a backup.
3. **Never edit, rename or delete a released migration.** Pre-releases count: 5.2.0-rc.1 has to be able to upgrade to
   5.2.0.
4. **Expand first, contract in the next minor.** During an upgrade the old containers still use the new schema.
5. **Move heavy work to a post-upgrade task**, because a migration blocks the upgrade.

`tests/Feature/MigrationRulesTest.php` checks rules 1 and 2, and `scripts/check-released-migrations.sh` checks rule 3
from the first 5.2 tag on. Rules 4 and 5 need a reviewer.

### Expand and contract

Example: `contracts.title` becomes `contracts.name`.

**Expand**, in 5.3: add the column and copy the data. The code of 5.3 uses only `name`, because it still runs while 5.4
drops `title`. If the old column were `NOT NULL`, this migration would also have to make it nullable.

```php
Schema::table('contracts', function (Blueprint $table) {
    $table->string('name')->nullable();
});

DB::table('contracts')->update(['name' => DB::raw('title')]);
```

**Contract**, in 5.4: copy the rows that containers of 5.2 wrote after the first copy, then drop the column. Until then,
the code has to accept that `name` is `null` in these rows.

```php
DB::table('contracts')->whereNull('name')->update(['name' => DB::raw('title')]);

Schema::table('contracts', function (Blueprint $table) {
    $table->dropColumn('title');
});
```

Set `min_upgrade_from` in `config/upgrade.php` to `5.3.0` in the same release. Otherwise an upgrade from 5.2 to 5.4 drops
the column while containers of 5.2 still use it.

### Post-upgrade tasks

`php artisan seatplus:upgrade` runs each task once, after all migrations. Implement `App\Upgrade\PostUpgradeTask` and
register the class in `config/upgrade.php`:

```php
'tasks' => [
    '5.3.0-enrich-assets' => EnrichAssets::class,
],
```

- A task that fails runs again with the next upgrade, so it must be idempotent.
- It should only dispatch jobs. The previous release has to know them, because its Horizon still works on the queue.
- It also runs on new installations and after the migrations of later releases. Remove it from the config once
  `min_upgrade_from` has reached its release.

## Commits and pull requests

- Branch from `main` and open the pull request against `main`.
- Write small [conventional commits](https://www.conventionalcommits.org), e.g. `fix(auth): …`. Mark a breaking change with
  `!`.
- Describe what changes and how you tested it.
- Run `composer test` first. A pull request needs a green `ci` check.
- Maintainers: [docs/releasing.md](docs/releasing.md) explains how a release is made.
