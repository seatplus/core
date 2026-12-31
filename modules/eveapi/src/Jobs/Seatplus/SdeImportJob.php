<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Jobs\Seatplus;

use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;

class SdeImportJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 3;

    /** @return list<int> */
    public function backoff(): array
    {
        return [5 * 60, 15 * 60];
    }

    public function handle(): void
    {
        if (Artisan::call('seatplus:sde-import') !== Command::SUCCESS) {
            throw new RuntimeException(trim(Artisan::output()));
        }
    }
}
