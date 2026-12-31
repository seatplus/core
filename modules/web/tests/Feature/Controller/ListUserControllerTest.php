<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Queue;
use Seatplus\Auth\Enums\RoleType;
use Seatplus\Auth\Models\AccessControl\RoleMembership;
use Seatplus\Auth\Models\CharacterUser;
use Seatplus\Auth\Models\Permissions\Role;
use Seatplus\Auth\Models\User;
use Seatplus\Eveapi\Models\Character\CharacterInfo;

beforeEach(function () {
    Queue::fake();
});

it('denies ListUserController to unauthenticated user', function () {
    $this->get(route('list.users'))
        ->assertRedirect();
});

it('denies ListUserController without permission', function () {
    $this->actingAs($this->test_user)
        ->get(route('list.users'))
        ->assertForbidden();
});

it('lists users for admin', function () {
    assignPermission($this->test_user, ['administrate access control groups']);

    $other_user = User::factory()->create();

    $this->actingAs($this->test_user)
        ->get(route('list.users'))
        ->assertOk()
        ->assertJsonFragment(['id' => $other_user->id]);
});

it('searches users by character name', function () {
    assignPermission($this->test_user, ['administrate access control groups']);

    $this->actingAs($this->test_user)
        ->get(route('list.users', ['name' => $this->test_character->name]))
        ->assertOk()
        ->assertJsonFragment(['id' => $this->test_user->id]);
});

it('finds a user by any of their characters (an alt), returning the main for display', function () {
    assignPermission($this->test_user, ['administrate access control groups']);

    // Add an alt to the test user; the main stays test_character.
    $alt = CharacterInfo::factory()->create(['name' => 'Alt Toon']);
    CharacterUser::create([
        'user_id' => $this->test_user->getKey(),
        'character_id' => $alt->character_id,
        'character_owner_hash' => sha1((string) $alt->character_id),
    ]);

    $this->actingAs($this->test_user)
        ->get(route('list.users', ['name' => 'Alt Toon']))
        ->assertOk()
        // matched via the alt, but the user is returned…
        ->assertJsonFragment(['id' => $this->test_user->id])
        // …with the user's MAIN character for the pill/row (camelCase mainCharacter)…
        ->assertJsonPath('data.0.mainCharacter.character_id', $this->test_user->main_character_id)
        // …and the alt's name available for the picker subtext.
        ->assertJsonFragment(['name' => 'Alt Toon']);
});

function makeModeratorOf(User $user, RoleType $type): void
{
    $role = Role::query()->findOrFail(Role::create(['name' => "{$type->value} group"])->id);
    $role->update(['type' => $type]);
    RoleMembership::query()->create([
        'role_id' => $role->id,
        'entity_type' => User::class,
        'entity_id' => $user->id,
        'can_moderate' => true,
    ]);
}

it('lets the moderator of a manual group search users', function () {
    makeModeratorOf($this->test_user, RoleType::MANUAL);

    $this->actingAs($this->test_user)
        ->getJson(route('list.users', ['name' => $this->test_character->name]))
        ->assertOk()
        ->assertJsonFragment(['id' => $this->test_user->id]);
});

it('denies the search to a moderator whose members join on their own', function (RoleType $type) {
    makeModeratorOf($this->test_user, $type);

    $this->actingAs($this->test_user)
        ->getJson(route('list.users', ['name' => $this->test_character->name]))
        ->assertForbidden();
})->with([RoleType::ON_REQUEST, RoleType::OPT_IN]);

it('denies the search to a plain member of a manual group', function () {
    makeModeratorOf($this->test_user, RoleType::MANUAL);
    RoleMembership::query()->update(['can_moderate' => false]);

    $this->actingAs($this->test_user)
        ->getJson(route('list.users', ['name' => $this->test_character->name]))
        ->assertForbidden();
});

it('does not list all users to a moderator', function (array $query) {
    makeModeratorOf($this->test_user, RoleType::MANUAL);

    $this->actingAs($this->test_user)
        ->getJson(route('list.users', $query))
        ->assertJsonValidationErrorFor('name');
})->with(['no name' => [[]], 'short name' => [['name' => 'ab']], 'spaces' => [['name' => '    ']]]);

it('takes wildcards in the name literally', function () {
    makeModeratorOf($this->test_user, RoleType::MANUAL);

    $this->actingAs($this->test_user)
        ->getJson(route('list.users', ['name' => '%%%']))
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

it('ignores the case of the name', function () {
    makeModeratorOf($this->test_user, RoleType::MANUAL);
    $this->test_character->update(['name' => 'Hopeful Pilot']);

    $this->actingAs($this->test_user)
        ->getJson(route('list.users', ['name' => 'hopeful']))
        ->assertOk()
        ->assertJsonFragment(['id' => $this->test_user->id]);
});
