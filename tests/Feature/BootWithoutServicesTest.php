<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

it('boots without opening a database connection', function () {
    expect(app()->resolved(Schedule::class))->toBeFalse()
        ->and(DB::getConnections())->toBeEmpty();
});

it('runs the commands of the image build without a database and Redis', function (string $command) {
    $directory = sys_get_temp_dir().'/seatplus-boot-'.bin2hex(random_bytes(6));
    File::makeDirectory($directory);

    try {
        $result = Process::path(base_path())
            ->env([
                'APP_ENV' => 'production',
                'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
                'APP_CONFIG_CACHE' => "{$directory}/config.php",
                'APP_ROUTES_CACHE' => "{$directory}/routes.php",
                'CACHE_DRIVER' => 'redis',
                'DB_HOST' => '127.0.0.1',
                'DB_PORT' => '1',
                'REDIS_HOST' => '127.0.0.1',
                'REDIS_PORT' => '1',
            ])
            ->run([PHP_BINARY, 'artisan', ...explode(' ', str_replace('{directory}', $directory, $command))]);

        expect($result->successful())->toBeTrue($result->output().$result->errorOutput())
            ->and(File::allFiles($directory))->not->toBeEmpty();
    } finally {
        File::deleteDirectory($directory);
    }
})->with([
    'wayfinder:generate --path={directory}',
    'config:cache',
    'route:cache',
]);

it('answers the liveness check from cached routes', function () {
    $file = sys_get_temp_dir().'/seatplus-routes-'.bin2hex(random_bytes(6)).'.php';

    try {
        Process::path(base_path())->env(['APP_ROUTES_CACHE' => $file])->run([PHP_BINARY, 'artisan', 'route:cache'])->throw();
        require $file;

        $this->get('/up/live')->assertNoContent();
    } finally {
        File::delete($file);
    }
});
