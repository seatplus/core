<?php

namespace Seatplus\Eveapi\Tests\Unit\Jobs\Support;

use Seatplus\EsiClient\EsiClient;
use Seatplus\Eveapi\Jobs\EsiJob;

class ThrowingEsiJob extends EsiJob
{
    public static \Throwable $throwable;

    public function executeJob(EsiClient $esi): void
    {
        throw self::$throwable;
    }

    public function tags(): array
    {
        return ['test', 'throwing'];
    }
}
