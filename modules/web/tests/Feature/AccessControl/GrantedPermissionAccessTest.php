<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Auth\Models\Permissions\Role;
use Seatplus\Auth\Models\User;
use Seatplus\Eveapi\Models\Assets\Asset;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Character\CharacterRole;
use Seatplus\Eveapi\Models\Contracts\Contract;
use Seatplus\Eveapi\Models\Corporation\CorporationDivision;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;

beforeEach(function () {
    assignPermission($this->test_user, 'administrate access control groups');

    $this->member = Event::fakeFor(fn () => User::factory()->create());
    CharacterRole::query()
        ->whereIn('character_id', $this->member->characters->pluck('character_id'))
        ->update(['roles' => []]);
});

function saveRoleWithMember(string $permission, int $entityId, string $entityType): void
{
    expect(Permission::query()->where('name', $permission)->exists())->toBeFalse();

    test()->actingAs(test()->test_user)
        ->post(route('acl.store'), [
            'name' => 'Auditors',
            'type' => 'manual',
            'affiliated' => [
                ['entity_id' => $entityId, 'entity_type' => $entityType, 'affiliation_type' => 'allowed'],
            ],
            'permissions' => [$permission],
        ])
        ->assertValid()
        ->assertRedirect();

    $role = Role::query()->where('name', 'Auditors')->firstOrFail();

    test()->post(route('acl.member.add', [$role->id, test()->member->id]))->assertRedirect();
    test()->actingAs(test()->member->refresh());
}

it('opens the wallets of the affiliated corporation only', function () {
    [$corporation, $other] = CorporationInfo::factory()->count(2)->create();

    foreach ([$corporation, $other] as $owner) {
        CorporationDivision::query()->create([
            'corporation_id' => $owner->corporation_id,
            'division_type' => 'wallet',
            'division_id' => 1,
            'name' => 'Master Wallet',
        ]);
    }

    $wallet = fn (CorporationInfo $corporation) => route('corporation.wallet', ['corporation_ids' => [$corporation->corporation_id]]);

    $this->actingAs($this->member)->get($wallet($corporation))->assertForbidden();

    saveRoleWithMember('wallet_journals', $corporation->corporation_id, 'corporation');

    $this->get($wallet($corporation))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('corporationDivisions', 1)
            ->where('corporationDivisions.0.corporation_id', $corporation->corporation_id));
    $this->get($wallet($other))->assertForbidden();
});

it('opens the assets of the affiliated character only', function () {
    [$character, $other] = Event::fakeFor(fn () => CharacterInfo::factory()->count(2)->create());

    $item = function (CharacterInfo $character): string {
        $asset = Asset::factory()->create([
            'assetable_id' => $character->character_id,
            'assetable_type' => CharacterInfo::class,
        ]);

        return route('character.item', ['character_id' => $character->character_id, 'item_id' => $asset->item_id]);
    };

    $this->actingAs($this->member)->get($item($character))->assertForbidden();

    saveRoleWithMember('assets', $character->character_id, 'character');

    $this->get($item($character))->assertOk();
    $this->get($item($other))->assertForbidden();
});

it('opens the contract of the affiliated character with the permission for contracts only', function (string $permission, int $status) {
    $character = Event::fakeFor(fn () => CharacterInfo::factory()->create());
    $contract = Contract::factory()->create();
    $character->contracts()->attach($contract->contract_id);

    saveRoleWithMember($permission, $character->character_id, 'character');

    $this->get(route('contract.details', ['character_id' => $character->character_id, 'contract_id' => $contract->contract_id]))
        ->assertStatus($status);
})->with([
    'contracts' => ['contracts', 200],
    'assets' => ['assets', 403],
]);
