<?php

namespace Acme\ExamplePlugin\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class LogGreeting implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        Log::info('Hello from the plugin');
    }
}
