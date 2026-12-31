<?php

use App\Upgrade\ReleaseVersion;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\ConsoleOutput;

// Usage: php upgrade.php <image version> <working|broken>, standing in for a container of that image.
require __DIR__.'/../../../../vendor/autoload.php';

$app = require __DIR__.'/../../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
Queue::fake();
$app->instance(ReleaseVersion::class, ReleaseVersion::parse($argv[1]));
$app->make('migrator')->path(__DIR__."/{$argv[2]}");

// Like artisan, so the exit code is the one a container would report.
exit($app->make(Kernel::class)->handle(new ArrayInput(['command' => 'seatplus:upgrade', '--force' => true, '--wait' => 10]), new ConsoleOutput));
