<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Seatplus\Auth\Enums\AffiliationType;
use Seatplus\Auth\Models\Permissions\Affiliation;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Auth\Models\Permissions\Role;
use Seatplus\Auth\Models\User;
use Seatplus\Eveapi\Models\Assets\Asset;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;
use Seatplus\Eveapi\Models\RefreshToken;
use Seatplus\Eveapi\Models\Wallet\WalletJournal;

function affiliatedEntities(array $input): mixed
{
    return test()->actingAs(test()->test_user)
        ->get(route('home', $input), [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'Dashboard/Index',
            'X-Inertia-Partial-Data' => 'affiliatedEntities',
        ])
        ->assertOk()
        ->json('props.affiliatedEntities');
}

it('lists no characters for a name that is not a character permission', function (string $permission) {
    $count = CharacterInfo::query()->count();
    $tokens = RefreshToken::query()->count();

    expect(affiliatedEntities(['permission' => $permission]))->toBe([])
        ->and($count)->toBeGreaterThan(0)
        ->and(CharacterInfo::query()->count())->toBe($count)
        ->and($tokens)->toBeGreaterThan(0)
        ->and(RefreshToken::query()->count())->toBe($tokens);
})->with(['truncate', 'delete', 'forceDelete', 'unknown', 'queue.manager', 'refreshToken', 'refreshToken.truncate', 'assets.truncate']);

it('lists the characters that have data for the permission', function (string $permission, string $model, string $morph) {
    $model::factory()->create([
        "{$morph}_id" => $this->test_character->character_id,
        "{$morph}_type" => CharacterInfo::class,
    ]);

    expect(collect(affiliatedEntities(['permission' => $permission]))->pluck('character_id')->all())
        ->toContain($this->test_character->character_id);
})->with([
    ['assets', Asset::class, 'assetable'],
    ['wallet_journals', WalletJournal::class, 'wallet_journable'],
]);

it('takes a permission name literally', function () {
    $foreign = Event::fakeFor(fn () => User::factory()->create())->characters->first();

    $foreignRole = Role::query()->forceCreate(['guard_name' => 'web', 'id' => 1, 'name' => 'Auditors']);
    Affiliation::query()->create([
        'role_id' => $foreignRole->id,
        'affiliatable_id' => $foreign->corporation_id,
        'affiliatable_type' => CorporationInfo::class,
        'type' => AffiliationType::ALLOWED->value,
    ]);

    $ownRole = Role::query()->forceCreate(['guard_name' => 'web', 'id' => 2, 'name' => 'Members']);
    $ownRole->givePermissionTo(Permission::findOrCreate('view access control'));
    $this->test_user->assignRole($ownRole);

    expect(affiliatedEntities(['type' => 'corporation', 'permission' => '*']))->toBe([]);
});
