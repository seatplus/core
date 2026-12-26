<?php

use App\Support\TrustedProxies;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    Route::get('trusted-proxies-test', fn () => ['ip' => request()->ip(), 'secure' => request()->isSecure()]);
});

function requestThroughProxy(string $proxy): array
{
    return test()
        ->withServerVariables(['REMOTE_ADDR' => $proxy])
        ->withHeaders(['X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Proto' => 'https'])
        ->get('http://localhost/trusted-proxies-test')
        ->assertSuccessful()
        ->json();
}

it('ignores forwarded headers by default', function () {
    expect(TrustedProxies::parse(null))->toBe([]);

    config(['trustedproxy.proxies' => TrustedProxies::parse(null)]);

    expect(requestThroughProxy('10.0.0.5'))->toBe(['ip' => '10.0.0.5', 'secure' => false]);
});

it('trusts forwarded headers only from the configured proxies', function (string $value) {
    config(['trustedproxy.proxies' => TrustedProxies::parse($value)]);

    expect(requestThroughProxy('10.0.0.5'))->toBe(['ip' => '203.0.113.7', 'secure' => true])
        ->and(requestThroughProxy('198.51.100.9'))->toBe(['ip' => '198.51.100.9', 'secure' => false]);
})->with([
    'address' => '10.0.0.5',
    'subnet' => '10.0.0.0/8',
    'list with spaces' => ' 192.0.2.1 , 10.0.0.5,2001:db8::/32 ',
    'private ranges' => 'private_ranges',
]);

it('trusts every proxy only when asked to', function () {
    config(['trustedproxy.proxies' => TrustedProxies::parse('*')]);

    expect(requestThroughProxy('198.51.100.9'))->toBe(['ip' => '203.0.113.7', 'secure' => true]);
});

it('rejects a value that is not a proxy', function (string $value) {
    expect(fn () => TrustedProxies::parse($value))->toThrow(InvalidArgumentException::class, 'TRUSTED_PROXIES');
})->with([
    'host name' => 'caddy',
    'boolean' => '1',
    'wildcard in a list' => '10.0.0.5,*',
    'double wildcard' => '**',
    'calling address' => 'REMOTE_ADDR',
    'empty entry' => '10.0.0.5,,10.0.0.6',
    'IPv4 subnet of everything' => '10.0.0.0/0',
    'IPv6 subnet of everything' => '::/0',
    'padded zero prefix' => '10.0.0.0/00',
    'IPv4 prefix too long' => '10.0.0.0/33',
    'IPv6 prefix too long' => '2001:db8::/129',
    'prefix is not a number' => '10.0.0.0/255.0.0.0',
    'missing prefix' => '10.0.0.0/',
]);

it('survives config:cache and stops it on a wrong value', function () {
    $cache = sys_get_temp_dir().'/'.Str::uuid().'.php';
    $cacheConfig = fn (string $proxies) => Process::path(base_path())
        ->env(['APP_CONFIG_CACHE' => $cache, 'TRUSTED_PROXIES' => $proxies])
        ->run([PHP_BINARY, 'artisan', 'config:cache']);

    try {
        expect($cacheConfig('10.0.0.0/8')->successful())->toBeTrue()
            ->and((require $cache)['trustedproxy']['proxies'])->toBe(['10.0.0.0/8']);

        File::delete($cache);

        expect($cacheConfig('caddy')->failed())->toBeTrue()
            ->and(File::exists($cache))->toBeFalse();
    } finally {
        File::delete($cache);
    }
});
