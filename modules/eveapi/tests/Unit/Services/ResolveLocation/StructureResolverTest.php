<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Seatplus\EsiClient\EsiClient;
use Seatplus\Eveapi\Jobs\Universe\ResolveUniverseStructureByIdJob;
use Seatplus\Eveapi\Models\RefreshToken;
use Seatplus\Eveapi\Models\Universe\Location;
use Seatplus\Eveapi\Models\Universe\Station;
use Seatplus\Eveapi\Models\Universe\Structure;
use Seatplus\Eveapi\Services\ResolveLocation\Resolver\StructureRefreshTokenFinder;
use Seatplus\Eveapi\Services\ResolveLocation\Resolver\StructureResolver;

beforeEach(function () {
    Queue::fake();
    Event::fake();

    $refreshToken = updateRefreshTokenScopes($this->test_character->refreshToken, ['esi-universe.read_structures.v1']);
    $refreshToken->save();
});

describe('isStation or recently updated structure', function () {

    beforeEach(function () {
        RefreshToken::truncate();
    });

    it('ends early if location is station', function () {

        // Arrange
        $station = Station::factory()->create();

        $location = Location::firstOrNew([
            'location_id' => $station->station_id,
            'locatable_id' => $station->station_id,
            'locatable_type' => Station::class,
        ]);

        $resolveStructurePipe = new StructureResolver;

        Log::shouldReceive()
            ->never();

        // Act
        $result = $resolveStructurePipe->handle($location);

        // Assert
        expect($result)->toBeFalse();
    });

    it('ends early if structure has recently been updated', function () {

        // Arrange
        $structure = Structure::factory()->make([
            'updated_at' => carbon()->subDays(6),
        ]);

        $structure->save();

        $structure = Structure::first();

        $location = Location::factory()->create([
            'location_id' => $structure->structure_id,
            'locatable_id' => $structure->structure_id,
            'locatable_type' => Structure::class,
        ]);

        $resolveStructurePipe = new StructureResolver;

        Log::shouldReceive()
            ->never();

        // Act
        $result = $resolveStructurePipe->handle($location);

        // Assert
        expect($result)->toBeFalse();
    });

});

describe('is potential structure', function () {

    beforeEach(function () {
        Location::truncate();
        Structure::truncate();

        // The resolver reports a success only if the job really ran.
        clearTestRedis();
        Queue::fake()->except(ResolveUniverseStructureByIdJob::class);
        mockTokenService();
        $esi = Mockery::mock(EsiClient::class);
        mockEsiTransport($esi, (object) ['name' => 'Structure', 'owner_id' => 1, 'solar_system_id' => 2, 'type_id' => 3]);
        app()->instance(EsiClient::class, $esi);
    });

    it('checks structure if location has not recently been updated', function () {

        // Arrange
        $locationId = 832_949_394;

        Structure::factory()->make([
            'updated_at' => carbon()->subDays(8),
            'structure_id' => $locationId,
        ])->save();

        $location = Location::firstOrNew([
            'location_id' => $locationId,
            'locatable_id' => $locationId,
            'locatable_type' => Structure::class,
        ]);

        $resolveStructurePipe = new StructureResolver($this->test_character->refreshToken);

        Log::shouldReceive('info')->once();

        // Act
        $result = $resolveStructurePipe->handle($location);

        // Assert
        expect($result)->toBeTrue();
    });

    it('creates location and returns early without refresh token', function () {

        // Arrange
        $locationId = 832_949_394;

        // Delete all RefreshTokens
        RefreshToken::truncate();

        expect(Location::count())->toBe(0);

        $location = Location::firstOrNew([
            'location_id' => $locationId,
        ]);

        $mockedRefreshTokenFinder = Mockery::mock(StructureRefreshTokenFinder::class);
        $mockedRefreshTokenFinder
            ->shouldReceive('findValidToken')
            ->once()
            ->andReturnNull();

        $resolveStructurePipe = new StructureResolver($mockedRefreshTokenFinder);

        Log::shouldReceive('warning')
            ->once();

        // Act
        $result = $resolveStructurePipe->handle($location);

        // Assert
        expect($result)->toBeFalse();

    });

    it('logs successfully resolved structure', function () {

        // Arrange
        $locationId = 832_949_394;

        expect(Location::count())->toBe(0)
            ->and(Structure::count())->toBe(0);

        $location = Location::firstOrNew([
            'location_id' => $locationId,
        ]);

        $resolveStructurePipe = new StructureResolver($this->test_character->refreshToken);

        Log::shouldReceive('info')->once();

        // Act
        $result = $resolveStructurePipe->handle($location);

        // Assert
        expect($result)->toBeTrue()
            ->and(Location::count())->toBe(1);

    });

    it('throws error if resolving structure fails', function () {

        // Arrange
        $locationId = 832_949_394;

        expect(Location::count())->toBe(0)
            ->and(Structure::count())->toBe(0);

        $location = Location::firstOrNew([
            'location_id' => $locationId,
        ]);

        $mockedRefreshTokenFinder = Mockery::mock(StructureRefreshTokenFinder::class)->makePartial();

        $mockedRefreshTokenFinder
            ->shouldReceive('findValidToken')
            ->once()
            ->andReturn($this->test_character->refreshToken);

        $mockedRefreshTokenFinder
            ->shouldReceive('markAsResolved')
            ->once()
            ->andThrow(new Exception('test'));

        $mockedRefreshTokenFinder
            ->shouldReceive('markAsFailed')
            ->once();

        $resolveStructurePipe = new StructureResolver($mockedRefreshTokenFinder);

        Log::shouldReceive('error')->once(); // once for the error and once for the exception

        // Act
        $result = $resolveStructurePipe->handle($location);

        // Assert
        expect($result)->toBeTrue()
            ->and(Location::count())->toBe(1);
    })->throws(Exception::class);

});
