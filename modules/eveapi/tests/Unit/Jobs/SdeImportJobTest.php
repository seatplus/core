<?php

use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Seatplus\Eveapi\Jobs\Seatplus\SdeImportJob;
use Seatplus\Eveapi\Services\Sde\SdeImportState;
use Seatplus\Eveapi\Services\Sde\SdeRelease;

it('calls seatplus:sde-import artisan command', function () {
    // Swap in a double of the Kernel *contract*: Artisan::shouldReceive() would build it
    // from the resolved concrete kernel, which Testbench declares final.
    $kernel = Mockery::mock(ConsoleKernel::class);
    $kernel->shouldReceive('call')
        ->once()
        ->with('seatplus:sde-import');

    Artisan::swap($kernel);

    (new SdeImportJob)->handle();
});

it('fails with the reason when the import fails', function () {
    Http::fake(['*' => Http::response('', 503)]);

    (new SdeImportJob)->handle();
})->throws(RequestException::class, '503');

it('remembers a failed import until the next one succeeds', function () {
    $state = new SdeImportState;
    $this->freezeSecond();

    (new SdeImportJob)->failed(new RuntimeException('CCP is offline.'));

    expect($state->lastFailure())->toBe(['failed_at' => now()->toIso8601String(), 'reason' => 'CCP is offline.'])
        ->and($state->lastImport())->toBeNull();

    $state->recordImport(new SdeRelease('20261217T111834Z', '2026-12-17T11:18:34Z', []));

    expect($state->lastFailure())->toBeNull();
});

it('shortens the reason of a failed import', function () {
    (new SdeImportJob)->failed(new RuntimeException(str_repeat('a', 10_000)));

    expect((new SdeImportState)->lastFailure()['reason'])->toHaveLength(503);
});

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

it('counts as importing from the dispatch until the job has ended', function () {
    Queue::fake();
    $state = resolve(SdeImportState::class);
    expect($state->isImporting())->toBeFalse();

    SdeImportJob::dispatch();
    expect($state->isImporting())->toBeTrue();

    new UniqueLock(cache()->store())->release(Queue::pushed(SdeImportJob::class)->sole());
    expect($state->isImporting())->toBeFalse();
});
