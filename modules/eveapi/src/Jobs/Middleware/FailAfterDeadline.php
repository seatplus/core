<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Jobs\Middleware;

use Closure;
use Illuminate\Support\Facades\Cache;
use Seatplus\Eveapi\Jobs\EsiJob;
use Seatplus\Eveapi\Listeners\RecordFirstJobStart;

class FailAfterDeadline
{
    private const int MINUTES = 30;

    public function handle(EsiJob $job, Closure $next): void
    {
        $firstStart = Cache::get(RecordFirstJobStart::cacheKey($job->job?->uuid()));

        if (is_numeric($firstStart) && now()->subMinutes(self::MINUTES)->getTimestamp() > (int) $firstStart) {
            $job->fail('The job was not done '.self::MINUTES.' minutes after its first start.');

            return;
        }

        $next($job);
    }
}
