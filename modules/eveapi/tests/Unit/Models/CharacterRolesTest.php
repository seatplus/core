<?php

use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Character\CharacterRole;

test('character has character roles relation test', function () {
    expect($this->test_character->roles)->toBeInstanceOf(CharacterRole::class);
});

test('character role has character relation test', function () {
    $characterRole = $this->test_character->roles;

    expect($characterRole->character)->toBeInstanceOf(CharacterInfo::class);
});

test('has role test', function () {
    $characterRole = CharacterRole::factory()->make([
        'roles' => ['Contract_Manager'],
    ]);

    expect($characterRole->hasRole('roles', 'Contract_Manager'))->toBeTrue();
});

test('has director role test', function () {
    $characterRole = CharacterRole::factory()->make([
        'roles' => ['Contract_Manager', 'Director'],
    ]);

    expect($characterRole->hasRole('roles', 'Hangar_Query_3'))->toBeTrue();
});

test('has no role in scope', function () {
    $characterRole = CharacterRole::factory()->make([
        'roles' => ['Contract_Manager', 'Director'],
        'roles_at_hq' => ['Hangar_Query_3'],
    ]);

    expect($characterRole->hasRole('roles_at_hq', 'Contract_Manager'))->toBeFalse();
});

it('returns false if scope is null', function () {
    $characterRole = CharacterRole::factory()->make([
        'roles' => ['Contract_Manager', 'Director'],
        'roles_at_hq' => null,
    ]);

    expect($characterRole->hasRole('roles_at_hq', 'Contract_Manager'))->toBeFalse();
});

it('answers a role check the same way in PHP and in a query', function (?array $stored, array $roles, bool $expected) {
    $characterRole = CharacterRole::factory()->create(['roles' => $stored, 'roles_at_hq' => null]);
    $other = CharacterRole::factory()->create(['roles' => null, 'roles_at_hq' => $stored]);

    $matches = fn (string $column) => CharacterRole::query()->withRole($column, $roles)->pluck('character_id')->all();

    expect(array_any($roles, fn (string $role) => $characterRole->hasRole('roles', $role)))->toBe($expected)
        ->and($matches('roles'))->toBe($expected ? [$characterRole->character_id] : [])
        ->and(array_any($roles, fn (string $role) => $other->hasRole('roles_at_hq', $role)))->toBe($expected)
        ->and($matches('roles_at_hq'))->toBe($expected ? [$other->character_id] : []);
})->with([
    'the role' => [['Trader'], ['Trader'], true],
    'another role' => [['Trader'], ['Accountant'], false],
    'any of several roles' => [['Trader'], ['Accountant', 'Trader'], true],
    'none of several roles' => [['Trader'], ['Accountant', 'Director'], false],
    'director implies a known role' => [['Director'], ['Accountant'], true],
    'director among others' => [['Trader', 'Director'], ['Accountant'], true],
    'director does not imply an unknown role' => [['Director'], ['Made_Up'], false],
    'an unknown role that is stored' => [['Made_Up'], ['Made_Up'], false],
    'an unknown and a matching role' => [['Trader'], ['Made_Up', 'Trader'], true],
    'an unknown and a missing role' => [['Trader'], ['Made_Up', 'Accountant'], false],
    'another case' => [['Director'], ['director'], false],
    'part of a role name' => [['Junior_Accountant'], ['Accountant'], false],
    'no requested role' => [['Director'], [], false],
    'no stored role' => [[], ['Trader'], false],
    'null' => [null, ['Trader'], false],
]);

it('accepts a single role in a query', function () {
    $characterRole = CharacterRole::factory()->create(['roles' => ['Trader']]);

    expect(CharacterRole::query()->withRole('roles', 'Trader')->sole()->is($characterRole))->toBeTrue();
});
