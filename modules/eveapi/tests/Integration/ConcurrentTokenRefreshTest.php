<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Redis;
use Seatplus\Eveapi\Models\RefreshToken;
use Seatplus\Eveapi\Services\Esi\AccessTokenProvider;
use Seatplus\Eveapi\Services\Esi\RefreshTokenGrantService;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

beforeEach(function () {
    // Other processes see only committed rows, and the test connection never commits.
    config([
        'cache.default' => 'redis',
        'database.connections.committed' => config('database.connections.'.config('database.default')),
    ]);
    $this->default_connection = config('database.default');
    DB::setDefaultConnection('committed');
    clearTestRedis();

    $this->character_id = Event::fakeFor(fn () => RefreshToken::factory()->create())->character_id;
});

afterEach(function () {
    DB::table('refresh_tokens')->where('character_id', $this->character_id)->delete();
    DB::purge('committed');
    DB::setDefaultConnection($this->default_connection);
    clearTestRedis();
});

/** @return list<Process> */
function requestAccessTokenInProcesses(int $characterId, int $count): array
{
    $config = base64_encode((string) json_encode([
        'app.key' => config('app.key'),
        'cache.default' => 'redis',
        'cache.prefix' => config('cache.prefix'),
        'cache.stores.redis' => config('cache.stores.redis'),
        'database.default' => 'committed',
        'database.connections.committed' => config('database.connections.committed'),
        'database.redis' => config('database.redis'),
    ]));

    $processes = array_map(fn () => new Process(
        [new PhpExecutableFinder()->find(), dirname(__DIR__).'/Support/request-access-token.php', (string) $characterId, $config],
        timeout: 90,
    ), range(1, $count));

    foreach ($processes as $process) {
        $process->start();
    }

    waitForRedis('test:ready', $count, $processes);
    Redis::set('test:go', 1);

    return $processes;
}

/** @param  list<Process>  $processes */
function waitForRedis(string $key, int $value, array $processes): void
{
    $deadline = microtime(true) + 60;

    while ((int) Redis::get($key) < $value) {
        foreach ($processes as $process) {
            if (! $process->isRunning()) {
                throw new RuntimeException($process->getOutput().$process->getErrorOutput());
            }
        }

        if (microtime(true) > $deadline) {
            throw new RuntimeException("{$key} never reached {$value}");
        }

        usleep(5_000);
    }
}

it('refreshes exactly once for concurrent processes', function () {
    $processes = requestAccessTokenInProcesses($this->character_id, 5);

    $tokens = array_map(function (Process $process) {
        $process->wait();
        expect($process->getExitCode())->toBe(0, $process->getErrorOutput());

        return $process->getOutput();
    }, $processes);

    expect((int) Redis::get('test:refreshes'))->toBe(1)
        ->and(array_unique($tokens))->toHaveCount(1)
        ->and($tokens[0])->toMatch('/^[0-9a-f]{64}$/')
        ->and(RefreshToken::findOrFail($this->character_id)->refresh_token)->toBe('rotated-1');
});

it('lets a login win over a refresh that is running in another process', function () {
    $processes = requestAccessTokenInProcesses($this->character_id, 1);
    waitForRedis('test:refreshes', 1, $processes);

    resolve(RefreshTokenGrantService::class)->store($this->character_id, 'login-refresh', 'login-access', 1200, ['public']);
    $processes[0]->wait();

    expect($processes[0]->getExitCode())->toBe(0, $processes[0]->getErrorOutput())
        ->and(RefreshToken::findOrFail($this->character_id)->refresh_token)->toBe('login-refresh')
        ->and(resolve(AccessTokenProvider::class)->get($this->character_id))->toBe('login-access');
});
