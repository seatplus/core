<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Services\Esi\Cache;

use Kevinrob\GuzzleCache\CacheEntry;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Seatplus\EsiClient\CacheMiddleware\Strategy\EsiPrivateCacheStrategy;

final class EsiCacheStrategy extends EsiPrivateCacheStrategy
{
    #[\Override]
    protected function getCacheObject(RequestInterface $request, ResponseInterface $response): ?CacheEntry
    {
        // A cached response would report its old limits again and hold back every job.
        return parent::getCacheObject(
            $request->withoutHeader('Authorization'),
            $response->withoutHeader('X-Ratelimit-Remaining')->withoutHeader('X-Esi-Error-Limit-Remain'),
        );
    }
}
