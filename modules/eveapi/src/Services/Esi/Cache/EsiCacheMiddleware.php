<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Services\Esi\Cache;

use Kevinrob\GuzzleCache\CacheMiddleware;
use Seatplus\EsiClient\CacheMiddleware\CacheMiddlewareInterface;

final class EsiCacheMiddleware extends CacheMiddleware implements CacheMiddlewareInterface
{
    // esi-client takes only HIT for cached, but a stale response is processed as well.
    public const string HEADER_CACHE_STALE = self::HEADER_CACHE_HIT;

    public function __construct()
    {
        parent::__construct(new EsiCacheStrategy(resolve(ProcessedResponseStorage::class)));
    }

    #[\Override]
    public function getCacheMiddleware(): CacheMiddleware
    {
        return $this;
    }
}
