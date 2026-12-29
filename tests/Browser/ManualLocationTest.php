<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\EsiClient\EsiClient;
use Seatplus\EsiSchema\Contracts\EsiRawResponse;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Universe\Location;
use Seatplus\Eveapi\Models\Universe\Station;
use Seatplus\Eveapi\Services\Esi\RefreshTokenGrantService;
use Seatplus\Web\Models\ManualLocation;

require_once __DIR__.'/helpers.php';

/*
 * Manual Locations lifecycle browser test — runs against the real assembled core app.
 * Walks a missing location end to end and screenshots each stage: it shows as
 * "Unknown Structure" in the assets view; a user opens the "Add location information" modal to
 * submit a name; an admin reviews and accepts the suggestion on the manage page; and the assets
 * view then shows the accepted name. Only ESI is faked: the modal's solar-system autosuggest
 * runs against a mocked EsiClient.
 */

uses(RefreshDatabase::class);

function fakeSolarSystemSearch(CharacterInfo $character): void
{
    // Stores an access token too, because a missing one would be refreshed against the live SSO.
    resolve(RefreshTokenGrantService::class)->store($character->character_id, 'refresh', 'access', 1200, ['esi-search.search_structures.v1']);

    $esi = Mockery::mock(EsiClient::class);
    $esi->shouldReceive('withToken')->andReturnSelf();
    $esi->shouldReceive('invoke')
        ->withArgs(fn (string $method, string $path): bool => $path === '/characters/{character_id}/search/')
        ->andReturn(new EsiRawResponse((object) ['solar_system' => [30000142]]));
    $esi->shouldReceive('invoke')
        ->withArgs(fn (string $method, string $path): bool => $path === '/universe/names/')
        ->andReturn(new EsiRawResponse([(object) ['id' => 30000142, 'name' => 'Jita', 'category' => 'solar_system']]));
    app()->instance(EsiClient::class, $esi);
}

function openLocationModal(mixed $page, int $locationId): void
{
    // The button sits in a nested scroll container that click() won't auto-scroll to.
    assetTextVisible($page, 'Add location information');
    $page->script("[...document.querySelectorAll('button')].find(b => b.textContent.includes('Add location information'))?.click()");
    $page->waitForText("Add location information for unknown structure ({$locationId})");
    $page->wait(1); // let the modal's 300ms enter transition finish so it's fully visible in the snap
}

function submitLocationModal(mixed $page, string $name): void
{
    $page->type('#location_name', $name);
    $page->type('input[placeholder="Search for a solar system"]', 'Jit');
    $page->waitForText('Jita');
    $page->click('Jita');
    $page->click('Submit');
}

it('walks a missing location from unknown → add → accepted → shown in assets', function (string $device) {
    $character = actingAsCharacter();
    $user = userOfCharacter($character->character_id);
    $user->givePermissionTo(Permission::findOrCreate('manage manual locations'));
    fakeSolarSystemSearch($character);

    // An asset sitting at an unresolved location: a universe_locations row with no locatable.
    $unknownId = 987654321;
    Location::factory()->create(['location_id' => $unknownId]);
    makeCharacterAsset($character, $unknownId, $unknownId);

    // 1) In assets the location shows as an unknown structure (LocationName resolves the header
    //    on-demand via the get.manual_location endpoint).
    $page = deviceVisit($device, '/character/assets');
    $page->assertNoSmoke();
    $page->waitForText('Character Assets');
    assetTextVisible($page, "Unknown Structure ({$unknownId})");
    snap($page, "manual-locations-lifecycle-1-unknown-{$device}");

    // 2) Clicking "Add location information" opens the submission modal (teleported to #destination).
    openLocationModal($page, $unknownId);
    snap($page, "manual-locations-lifecycle-2-add-{$device}");

    // 3) The user submits a name through the modal, which closes on success. The admin then
    //    reviews and accepts it on the manage page.
    submitLocationModal($page, 'Some Awesome Fortizar');
    $page->assertNotPresent('#location_name');
    $page->assertNoSmoke();

    $suggestion = ManualLocation::query()->sole();
    expect($suggestion->location_id)->toBe($unknownId)
        ->and($suggestion->user_id)->toBe($user->id)
        ->and($suggestion->name)->toBe('Some Awesome Fortizar')
        ->and($suggestion->solar_system_id)->toBe(30000142);

    $manage = deviceVisit($device, route('manage.manual_locations', absolute: false));
    $manage->assertNoSmoke();
    $manage->waitForText('Manual Locations');
    $manage->waitForText('This location could not be resolved'); // deferred list resolved
    // The radio option's label is "{system|'?'} - {name}"; no system is seeded, so match the
    // exact label text (pest-browser click targets an element by its exact text).
    $manage->waitForText('? - Some Awesome Fortizar');
    snap($manage, "manual-locations-lifecycle-3-review-{$device}");
    $manage->click('? - Some Awesome Fortizar');                  // select the radio option
    $manage->click('Save');                                       // accept it

    // 4) The assets view now shows the accepted name instead of "Unknown Structure".
    $resolved = deviceVisit($device, '/character/assets');
    $resolved->assertNoSmoke();
    $resolved->waitForText('Character Assets');
    assetTextVisible($resolved, 'Some Awesome Fortizar');
    snap($resolved, "manual-locations-lifecycle-4-resolved-{$device}");
})->with(['desktop', 'iphone']);

it('shows in the modal why a suggestion is refused', function (string $device) {
    $character = actingAsCharacter();
    fakeSolarSystemSearch($character);

    $locationId = 987654321;
    $location = Location::factory()->create(['location_id' => $locationId]);
    makeCharacterAsset($character, $locationId, $locationId);

    $page = deviceVisit($device, '/character/assets');
    openLocationModal($page, $locationId);

    // The location gets resolved while the user still has the page open.
    $station = Station::factory()->create();
    $location->update(['locatable_id' => $station->station_id, 'locatable_type' => Station::class]);

    submitLocationModal($page, 'Some Awesome Fortizar');
    $page->waitForText('The location id has already been taken.');
    $page->assertNoSmoke();
    snap($page, "manual-locations-refused-{$device}");

    expect(ManualLocation::query()->count())->toBe(0);
})->with(['desktop', 'iphone']);
