<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Services\Cache;

use Illuminate\Cache\RedisStore;
use Illuminate\Redis\Connections\PhpRedisConnection;
use RuntimeException;

// Laravel's own flush runs FLUSHDB, which also deletes what others keep in the same Redis database.
class PrefixedRedisStore extends RedisStore
{
    #[\Override]
    public function flush(): bool
    {
        /** @var PhpRedisConnection $connection */
        $connection = $this->connection();

        return $this->deletePrefixedKeys($connection);
    }

    #[\Override]
    public function flushLocks(): bool
    {
        if (! $this->hasSeparateLockStore()) {
            throw new RuntimeException('Flushing locks is only supported when the lock store is separate from the cache store.');
        }

        /** @var PhpRedisConnection $connection */
        $connection = $this->lockConnection();

        return $this->deletePrefixedKeys($connection);
    }

    private function deletePrefixedKeys(PhpRedisConnection $connection): bool
    {
        $connectionPrefix = $connection->_prefix('');
        $pattern = addcslashes($connectionPrefix.$this->prefix, '*?[]\\').'*';
        $cursor = null;

        while (($page = $connection->scan($cursor, ['match' => $pattern, 'count' => 1000])) !== false) {
            [$cursor, $keys] = $page;

            if ($keys !== []) {
                // SCAN returns full key names, but UNLINK adds the connection prefix again.
                $connection->unlink(array_map(fn (string $key) => substr($key, strlen($connectionPrefix)), $keys));
            }
        }

        return true;
    }
}
