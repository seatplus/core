<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Services\Esi\Cache;

use Closure;
use Illuminate\Support\Facades\Cache;
use Kevinrob\GuzzleCache\CacheEntry;
use Kevinrob\GuzzleCache\Storage\CacheStorageInterface;
use Kevinrob\GuzzleCache\Storage\LaravelCacheStorage;

// A job skips cached responses, so only what a job has written to the database may be stored.
final class ProcessedResponseStorage implements CacheStorageInterface
{
    /** @var array<string, CacheEntry>|null */
    private ?array $pending = null;

    /** @param Closure(): bool $process returns whether the responses it fetched are processed */
    public function storeWhenProcessed(Closure $process): void
    {
        $outerPending = $this->pending;
        $this->pending = [];

        try {
            if ($process()) {
                foreach ($this->pending as $key => $entry) {
                    $this->files()->save($key, $entry);
                }
            }
        } finally {
            $this->pending = $outerPending;
        }
    }

    #[\Override]
    public function fetch($key): ?CacheEntry
    {
        return $this->files()->fetch($key);
    }

    #[\Override]
    public function save($key, CacheEntry $data): bool
    {
        if ($this->pending === null) {
            return false;
        }

        $this->pending[$key] = $data;

        return true;
    }

    #[\Override]
    public function delete($key): bool
    {
        return $this->files()->delete($key);
    }

    private function files(): LaravelCacheStorage
    {
        return new LaravelCacheStorage(Cache::store('file'));
    }
}
