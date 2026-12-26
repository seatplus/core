<?php

namespace App\Upgrade;

use App\Exceptions\NotReady;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDOException;

class Installation
{
    private const string TABLE = 'seatplus_installation';

    public function __construct(
        private readonly Migrator $migrator,
        private readonly ReleaseVersion $image,
    ) {}

    public function isTracked(): bool
    {
        return Schema::hasTable(self::TABLE);
    }

    public function hasRunMigrations(): bool
    {
        return $this->migrator->repositoryExists() && $this->migrator->getRepository()->getRan() !== [];
    }

    public function currentVersion(): ?string
    {
        return $this->text('current_version');
    }

    public function preUpgradedTo(): ?string
    {
        return $this->text('pre_upgraded_to');
    }

    /** @return array<string, class-string<PostUpgradeTask>> */
    public function pendingTasks(): array
    {
        return array_diff_key(config()->array('upgrade.tasks'), array_flip($this->completedTasks()));
    }

    public function completeTask(string $name): void
    {
        $this->write(['completed_tasks' => json_encode([...$this->completedTasks(), $name], JSON_THROW_ON_ERROR)]);
    }

    public function recordVersion(string $version): void
    {
        $current = $this->currentVersion();

        if ($current === $version) {
            return;
        }

        $this->write(['current_version' => $version, 'previous_version' => $current]);
    }

    public function hasPendingMigrations(): bool
    {
        // Compares with the files of this image only, so an old image stays ready after a newer one failed to upgrade.
        $files = $this->migrator->getMigrationFiles([database_path('migrations'), ...$this->migrator->paths()]);

        return array_diff(array_keys($files), $this->migrator->getRepository()->getRan()) !== [];
    }

    /** @throws NotReady */
    public function ensureReady(): void
    {
        try {
            if ($this->hasPendingMigrations()) {
                throw new NotReady('migrations are pending');
            }

            // Developers migrate by hand, so their untagged builds have no recorded version to compare.
            if (($this->image->isRelease || app()->isProduction()) && $this->currentVersion() !== $this->image->name) {
                throw new NotReady('the installed version differs from the image');
            }
        } catch (PDOException) {
            throw new NotReady('the database is unreachable or not installed');
        }
    }

    /** @return list<string> */
    private function completedTasks(): array
    {
        return json_decode($this->text('completed_tasks') ?? '[]', true, flags: JSON_THROW_ON_ERROR);
    }

    private function text(string $column): ?string
    {
        $value = $this->row()->value($column);

        return is_string($value) ? $value : null;
    }

    /** @param array<string, string|null> $values */
    private function write(array $values): void
    {
        $this->row()->updateOrInsert(['id' => 1], fn (bool $exists): array => [
            ...$values,
            'updated_at' => now(),
            ...($exists ? [] : ['created_at' => now()]),
        ]);
    }

    private function row(): Builder
    {
        return DB::table(self::TABLE);
    }
}
