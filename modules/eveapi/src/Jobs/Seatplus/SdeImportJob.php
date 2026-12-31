<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Jobs\Seatplus;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Seatplus\Eveapi\Services\Sde\SdeImportState;
use Throwable;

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
        Artisan::call('seatplus:sde-import');
    }

    public function failed(Throwable $exception): void
    {
        resolve(SdeImportState::class)->recordFailure(Str::limit($exception->getMessage(), 500));
    }
}
