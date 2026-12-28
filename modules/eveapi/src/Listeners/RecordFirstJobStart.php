<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Listeners;

use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Cache;

class RecordFirstJobStart
{
    public static function cacheKey(?string $uuid): string
    {
        return "job-first-start:{$uuid}";
    }

    public function handle(JobProcessing $event): void
    {
        $key = self::cacheKey($event->job->uuid());
        $now = now()->getTimestamp();

        // queue:retry keeps the UUID and only resets the attempts.
        if ($event->job->attempts() === 1) {
            Cache::put($key, $now, now()->addDay());

            return;
        }

        Cache::add($key, $now, now()->addDay());
    }
}
