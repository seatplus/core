<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Seatplus\Eveapi\Events\EsiScopesChanged;
use Seatplus\Eveapi\Events\RefreshTokenCreated;
use Seatplus\Eveapi\Jobs\Seatplus\UpdateCharacter;
use Seatplus\Eveapi\Jobs\Seatplus\UpdateCorporation;
use Seatplus\Eveapi\Models\RefreshToken;
use Seatplus\Eveapi\Services\Esi\RefreshTokenGrantService;

function grantScopes(RefreshToken $refreshToken, array $scopes): void
{
    resolve(RefreshTokenGrantService::class)->store($refreshToken->character_id, 'refresh', 'access', 1200, $scopes);
}

it('generates an event', function () {
    Event::fake();

    $refreshToken = RefreshToken::factory()->create();

    Event::assertDispatched(RefreshTokenCreated::class, fn ($e) => $e->refreshToken === $refreshToken);
});

it('queues update character job', function () {
    Queue::fake();

    $refreshToken = RefreshToken::factory()->create();

    Queue::assertPushedOn('high', UpdateCharacter::class);
});

it('queues update character job after scope change', function () {
    $refreshToken = Event::fakeFor(fn () => RefreshToken::factory()->scopes(['esi-assets.read_assets.v1', 'esi-universe.read_structures.v1'])->create());

    Queue::fake();

    grantScopes($refreshToken, ['public']);

    Queue::assertPushedOn('high', UpdateCharacter::class);
});

it('does not queues update character job after no scope change', function () {
    $refreshToken = Event::fakeFor(fn () => RefreshToken::factory()->scopes(['esi-assets.read_assets.v1', 'esi-universe.read_structures.v1'])->create());

    Queue::fake();

    grantScopes($refreshToken, ['esi-assets.read_assets.v1', 'esi-universe.read_structures.v1']);

    Queue::assertNotPushed(UpdateCharacter::class);
});

it('queues update corporation job after scope change', function () {
    $refreshToken = $this->test_character->refreshToken;

    Queue::fake();

    grantScopes($refreshToken, ['updating']);

    Queue::assertPushedOn('high', UpdateCorporation::class);
});

it('ignores a scope change of a token that was deleted in the meantime', function () {
    $refreshToken = $this->test_character->refreshToken;
    $refreshToken->delete();

    Queue::fake();

    event(new EsiScopesChanged($refreshToken->character_id, ['gained']));

    Queue::assertNothingPushed();
});
