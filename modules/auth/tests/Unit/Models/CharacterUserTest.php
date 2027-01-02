<?php

use Illuminate\Database\UniqueConstraintViolationException;
use Seatplus\Auth\Models\CharacterUser;

it('has character', function () {
    $test_user = $this->test_user;

    $character_user = $test_user->characterUsers->first();

    expect($character_user->character->character_id)->toBe($this->test_character->character_id);
});

it('belongs to exactly one user', function () {
    $character_user = $this->test_user->characterUsers->first();

    expect(fn () => CharacterUser::factory()->create(['character_id' => $character_user->character_id]))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('is found, changed and deleted by its character', function () {
    $other = CharacterUser::factory()->create(['user_id' => $this->test_user->id]);
    $character_user = CharacterUser::findOrFail($this->test_character->character_id);

    $character_user->update(['character_owner_hash' => 'changed']);

    expect($character_user->fresh()->character_owner_hash)->toBe('changed')
        ->and($other->fresh()->character_owner_hash)->not->toBe('changed');

    $character_user->delete();

    expect($this->test_user->characterUsers()->pluck('character_id')->all())->toBe([$other->character_id]);
});

it('does not serialize the owner hash', function () {
    $character_user = $this->test_user->characterUsers->first();

    expect($character_user->character_owner_hash)->not->toBeEmpty()
        ->and($character_user->toArray())->toHaveKey('character_id')->not->toHaveKey('character_owner_hash');
});
