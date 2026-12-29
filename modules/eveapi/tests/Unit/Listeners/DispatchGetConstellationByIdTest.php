<?php

use Seatplus\Eveapi\Events\UniverseSystemCreated;
use Seatplus\Eveapi\Jobs\Universe\ResolveUniverseConstellationByConstellationIdJob;
use Seatplus\Eveapi\Listeners\DispatchGetConstellationById;
use Seatplus\Eveapi\Models\Universe\System;

beforeEach(function () {
    Queue::fake();
});

it('dispatches job when constellation is null', function () {

    $system = System::factory()->noConstellation()->make();

    $event = new UniverseSystemCreated($system);

    $listener = new DispatchGetConstellationById;
    $listener->handle($event);

    Queue::assertPushedOn('default',
        ResolveUniverseConstellationByConstellationIdJob::class,
        fn ($job) => $job->constellationId === $system->constellation_id
    );
});

it('does not dispatch job when constellation is not null', function () {
    $event = new UniverseSystemCreated(System::factory()->make());

    $listener = new DispatchGetConstellationById;
    $listener->handle($event);

    Queue::assertNotPushed(ResolveUniverseConstellationByConstellationIdJob::class);
});
