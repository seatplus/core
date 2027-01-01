<?php

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Event;
use Seatplus\Auth\Models\Permissions\Affiliation;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Auth\Models\Permissions\Role;
use Seatplus\Auth\Models\User;
use Seatplus\Eveapi\Enums\EveapiPermission;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;
use Seatplus\Web\Services\GetAffiliatedIds;

it('fails closed when asked to constrain a non character column to affiliated except owned', function () {
    // The affiliated-except-owned primitive covers the character id-space only: corporation roles
    // grant corporation ids, which this method has no way to subtract owned characters from. Guessing
    // an id-space would silently widen a listing, so it throws instead.
    expect(fn () => new GetAffiliatedIds($this->test_user)->constrainToAffiliatedCharactersExceptOwned(
        query: CorporationInfo::query(),
        column: 'corporation_id',
        permissions: 'can open or close corporations recruitment',
    ))->toThrow(InvalidArgumentException::class);
});

it('takes a permission as enum, as string or as a list of both', function (BackedEnum|string|array $permissions, Closure $covers) {
    [$character, $corporation] = Event::fakeFor(fn () => [CharacterInfo::factory()->create(), CorporationInfo::factory()->create()]);
    $role = Role::create(['name' => 'recruiter']);
    $role->givePermissionTo(Permission::findOrCreate('can accept or deny applications'));

    foreach ([CharacterInfo::class => $character->character_id, CorporationInfo::class => $corporation->corporation_id] as $type => $id) {
        Affiliation::create(['role_id' => $role->id, 'affiliatable_id' => $id, 'affiliatable_type' => $type, 'type' => 'allowed']);
    }

    $holder = Event::fakeFor(fn () => User::factory()->create())->assignRole($role);

    expect($covers(new GetAffiliatedIds($holder), $permissions, $character->character_id, $corporation->corporation_id))->toBeTrue()
        ->and($covers(new GetAffiliatedIds($this->test_user), $permissions, $character->character_id, $corporation->corporation_id))->toBeFalse();
})->with([
    'enum' => [EveapiPermission::ReviewApplications],
    'string' => ['can accept or deny applications'],
    'list of enums' => [[EveapiPermission::Assets, EveapiPermission::ReviewApplications]],
    'enum in a mixed list' => [['assets', EveapiPermission::ReviewApplications]],
    'string in a mixed list' => [[EveapiPermission::Assets, 'can accept or deny applications']],
])->with([
    'constrainToSelectionOrOwned' => [fn (GetAffiliatedIds $ids, BackedEnum|string|array $permissions, int $character) => CharacterInfo::query()
        ->tap(fn (Builder $query) => $ids->constrainToSelectionOrOwned($query, 'character_id', [$character], $permissions))->exists()],
    'constrainToAffiliated, characters' => [fn (GetAffiliatedIds $ids, BackedEnum|string|array $permissions, int $character) => CharacterInfo::query()
        ->tap(fn (Builder $query) => $ids->constrainToAffiliated($query, 'character_id', $permissions))->where('character_id', $character)->exists()],
    'constrainToAffiliated, corporations' => [fn (GetAffiliatedIds $ids, BackedEnum|string|array $permissions, int $character, int $corporation) => CorporationInfo::query()
        ->tap(fn (Builder $query) => $ids->constrainToAffiliated($query, 'corporation_id', $permissions))->where('corporation_id', $corporation)->exists()],
    'constrainToAffiliatedCharactersExceptOwned' => [fn (GetAffiliatedIds $ids, BackedEnum|string|array $permissions, int $character) => CharacterInfo::query()
        ->tap(fn (Builder $query) => $ids->constrainToAffiliatedCharactersExceptOwned($query, 'character_id', $permissions))->where('character_id', $character)->exists()],
    'coversCorporation' => [fn (GetAffiliatedIds $ids, BackedEnum|string|array $permissions, int $character, int $corporation) => $ids->coversCorporation($corporation, $permissions)],
    'coversCharacter' => [fn (GetAffiliatedIds $ids, BackedEnum|string|array $permissions, int $character) => $ids->coversCharacter($character, $permissions)],
]);
