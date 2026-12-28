<?php

use Illuminate\Support\Facades\Bus;
use Seatplus\Eveapi\EveapiServiceProvider;
use Seatplus\Eveapi\Models\BatchStatistic;

it('has duration attribute', function () {
    $batchStatistic = BatchStatistic::factory()->create([
        'started_at' => now(),
        'finished_at' => now()->addMinutes(5),
    ]);

    expect($batchStatistic->duration)->toBe(5 * 60);
});

test('BatchStatistic factory has finished state ', function () {
    $batchStatistic = BatchStatistic::factory()->finished()->create();

    expect($batchStatistic->started_at)->toBeInstanceOf(Carbon\Carbon::class)
        ->and($batchStatistic->finished_at)->toBeInstanceOf(Carbon\Carbon::class)
        ->and($batchStatistic->duration)->toBeGreaterThan(0);
});

it('stores the configuration of the main supervisor', function (string $environment) {
    config(['app.env' => $environment, 'eveapi.config.queue.workers' => 1000]);
    new EveapiServiceProvider(app())->configureHorizon();
    $batch = Bus::batch([])->name('test')->dispatch();

    $configuration = BatchStatistic::createEntry($batch)->fresh()->queue_balancing_configuration;

    expect(json_decode($configuration, true))->toMatchArray(['queue' => ['high', 'default', 'low'], 'balance' => false]);
})->with(['local', 'production']);
