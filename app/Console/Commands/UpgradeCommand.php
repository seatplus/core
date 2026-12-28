<?php

namespace App\Console\Commands;

use App\Exceptions\UpgradeRefused;
use App\Upgrade\Installation;
use App\Upgrade\PostUpgradeTask;
use App\Upgrade\ReleaseVersion;
use App\Upgrade\UpgradePolicy;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Database\Connection;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use PDO;
use PDOException;
use Throwable;

class UpgradeCommand extends Command
{
    use ConfirmableTrait;

    public const int LOCK_KEY = 520_000_001;

    private const string LOCK_CONNECTION = 'seatplus_upgrade_lock';

    private const int SECONDS_BETWEEN_PROGRESS_LINES = 10;

    protected $signature = 'seatplus:upgrade
        {--force : Run without confirmation in production}
        {--wait=60 : Seconds to wait for the database}';

    protected $description = 'Install Seatplus or upgrade the database to the version of this image';

    public function handle(Installation $installation, UpgradePolicy $policy, ReleaseVersion $image): int
    {
        if (! $this->confirmToProceed()) {
            return self::FAILURE;
        }

        try {
            $this->checkAppKey();

            return $this->withLock(function () use ($installation, $policy, $image): int {
                $this->preflight($installation, $policy, $image);

                return $this->upgrade($installation, $image);
            });
        } catch (UpgradeRefused $refusal) {
            $this->components->error($refusal->getMessage());

            return self::FAILURE;
        }
    }

    private function preflight(Installation $installation, UpgradePolicy $policy, ReleaseVersion $image): void
    {
        if (! $installation->isTracked()) {
            if ($installation->hasRunMigrations()) {
                throw new UpgradeRefused('This database belongs to a Seatplus version before 5.2, which cannot be upgraded. Seatplus 5.2 needs a fresh database.');
            }

            return;
        }

        $installed = $installation->currentVersion();

        if ($installed !== null) {
            $policy->check(ReleaseVersion::parse($installed), $image, $installation->preUpgradedTo());
        }
    }

    private function upgrade(Installation $installation, ReleaseVersion $image): int
    {
        // Jobs skip cached ESI responses, so fields that only the new version imports would stay empty.
        Cache::store('file')->flush();

        if ($this->isUpToDate($installation, $image)) {
            $this->components->info("Seatplus is already on {$image->name}.");

            return self::SUCCESS;
        }

        if ($this->call('migrate', ['--force' => true]) !== self::SUCCESS) {
            return self::FAILURE;
        }

        $this->resetPermissionCache();

        foreach ($installation->pendingTasks() as $name => $class) {
            $this->components->info("Running post-upgrade task {$name}.");
            $this->task($class)->run();
            $installation->completeTask($name);
        }

        $installation->recordVersion($image->name);
        $this->components->info("Seatplus is now on {$image->name}.");

        return self::SUCCESS;
    }

    private function resetPermissionCache(): void
    {
        try {
            $this->call('permission:cache-reset');
        } catch (Throwable $exception) {
            // The cache only delays new permissions, so it must not stop an upgrade whose migrations already ran.
            report($exception);
            $this->components->warn('The permission cache could not be reset, so new permissions may be missing for up to 24 hours. Run `php artisan permission:cache-reset` once the cache is reachable.');
        }
    }

    private function isUpToDate(Installation $installation, ReleaseVersion $image): bool
    {
        return $installation->isTracked()
            && $installation->currentVersion() === $image->name
            && ! $installation->hasPendingMigrations()
            && $installation->pendingTasks() === [];
    }

    /** @param class-string<PostUpgradeTask> $class */
    private function task(string $class): PostUpgradeTask
    {
        return $this->laravel->make($class);
    }

    private function checkAppKey(): void
    {
        $key = config('app.key');

        if (! is_string($key) || $key === '') {
            throw new UpgradeRefused('APP_KEY is missing. Set the key this installation was created with, or generate one with `php artisan key:generate --show` for a new installation.');
        }

        $bytes = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7)) : $key;

        if (! Encrypter::supported($bytes, config()->string('app.cipher'))) {
            throw new UpgradeRefused('APP_KEY is invalid. Restore the complete key, including its base64: prefix.');
        }
    }

    /** @param Closure(): int $callback */
    private function withLock(Closure $callback): int
    {
        $config = DB::connection()->getConfig();

        if ($config['driver'] !== 'pgsql') {
            throw new UpgradeRefused("Seatplus needs PostgreSQL, but DB_CONNECTION uses the driver {$config['driver']}.");
        }

        // The lock belongs to this session: it needs a direct connection, never a transaction-mode pooler such as PgBouncer.
        DB::connectUsing(self::LOCK_CONNECTION, [
            ...$config,
            'name' => self::LOCK_CONNECTION,
            'options' => [PDO::ATTR_TIMEOUT => 5] + ($config['options'] ?? []),
        ], force: true);

        $connection = DB::connection(self::LOCK_CONNECTION);

        try {
            $this->waitForDatabase($connection);
            $this->waitForLock($connection);

            return $callback();
        } finally {
            DB::purge(self::LOCK_CONNECTION);
        }
    }

    private function waitForDatabase(Connection $connection): void
    {
        $seconds = (int) $this->option('wait');
        $deadline = now()->addSeconds($seconds);

        while (true) {
            try {
                $connection->getPdo();

                return;
            } catch (PDOException $exception) {
                if (now()->greaterThanOrEqualTo($deadline)) {
                    throw new UpgradeRefused("The database was not reachable after {$seconds} seconds: {$exception->getMessage()}", previous: $exception);
                }
            }

            Sleep::for(1)->second();
        }
    }

    private function waitForLock(Connection $connection): void
    {
        $waited = 0;

        while (! $connection->scalar('select pg_try_advisory_lock(?)', [self::LOCK_KEY])) {
            if ($waited % self::SECONDS_BETWEEN_PROGRESS_LINES === 0) {
                $this->components->info("Waiting for another upgrade of this database to finish ({$waited} s).");
            }

            Sleep::for(1)->second();
            $waited++;
        }
    }
}
