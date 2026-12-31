<?php

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Facades\Artisan;
use Seatplus\Eveapi\Jobs\Seatplus\SdeImportJob;

it('calls seatplus:sde-import artisan command', function () {
    // Swap in a double of the Kernel *contract*: Artisan::shouldReceive() would build it
    // from the resolved concrete kernel, which Testbench declares final.
    $kernel = Mockery::mock(ConsoleKernel::class);
    $kernel->shouldReceive('call')
        ->once()
        ->with('seatplus:sde-import')
        ->andReturn(0);

    Artisan::swap($kernel);

    (new SdeImportJob)->handle();
});

it('fails with the reason when the import fails', function () {
    $kernel = Mockery::mock(ConsoleKernel::class);
    $kernel->shouldReceive('call')->once()->andReturn(1);
    $kernel->shouldReceive('output')->once()->andReturn("  ERROR  Download failed: HTTP 503.\n");

    Artisan::swap($kernel);

    (new SdeImportJob)->handle();
})->throws(RuntimeException::class, 'Download failed: HTTP 503.');

it('retries a failed import before the next scheduled one', function () {
    $job = new SdeImportJob;

    expect($job->tries)->toBe(3)
        ->and($job->backoff())->toBe([5 * 60, 15 * 60]);
});

it('is unique', function () {
    expect(new SdeImportJob)->toBeInstanceOf(ShouldBeUnique::class);
});

it('has extended timeout', function () {
    $job = new SdeImportJob;

    expect($job->timeout)->toBe(600);
});
