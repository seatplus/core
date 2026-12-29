<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Redis;
use Orchestra\Testbench\Foundation\Application;
use Seatplus\Eveapi\EveapiServiceProvider;
use Seatplus\Eveapi\Services\Esi\AccessTokenProvider;
use Seatplus\Eveapi\Tests\Support\FakeCcp;

// The package has a vendor directory of its own only when it is installed alone.
$packageAutoloader = __DIR__.'/../../vendor/autoload.php';
require is_file($packageAutoloader) ? $packageAutoloader : __DIR__.'/../../../../vendor/autoload.php';

// @phpstan-ignore variable.undefined (PHP sets it on the command line)
[, $characterId, $config] = $argv;

$app = Application::create(options: ['extra' => ['dont-discover' => ['*']]]);
$app->make('config')->set(json_decode(base64_decode($config), true));
$app->register(EveapiServiceProvider::class);

FakeCcp::fake(function () {
    $refresh = Redis::incr('test:refreshes');
    // Long enough for every other process to reach the lock.
    usleep(1_500_000);

    return FakeCcp::granted("rotated-{$refresh}", FakeCcp::accessToken("process-{$refresh}"));
});

Redis::incr('test:ready');

$deadline = microtime(true) + 60;
while (! Redis::exists('test:go') && microtime(true) < $deadline) {
    usleep(5_000);
}

echo hash('sha256', $app->make(AccessTokenProvider::class)->get((int) $characterId));
