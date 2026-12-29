<?php

use Illuminate\Support\Facades\Queue;
use Seatplus\Eveapi\Events\UniverseConstellationCreated;
use Seatplus\Eveapi\Jobs\Universe\ResolveUniverseRegionByRegionIdJob;
use Seatplus\Eveapi\Listeners\DispatchGetRegionById;
use Seatplus\Eveapi\Models\Universe\Constellation;

beforeEach(function () {
    Queue::fake();
});

it('dispatches job when region is null', function () {
    $constellation = Constellation::factory()->noRegion()->make();

    $event = new UniverseConstellationCreated($constellation);

    $listener = new DispatchGetRegionById;
    $listener->handle($event);

    Queue::assertPushedOn('default', ResolveUniverseRegionByRegionIdJob::class);
});

it('does not dispatch job when region already exists', function () {
    $event = new UniverseConstellationCreated(Constellation::factory()->make());

    $listener = new DispatchGetRegionById;
    $listener->handle($event);

    Queue::assertNotPushed(ResolveUniverseRegionByRegionIdJob::class);
});
