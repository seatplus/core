<?php

use Illuminate\Support\Facades\DB;
use Seatplus\Auth\Listeners\ReactOnCharacterEnteredDoomheim;
use Seatplus\Auth\Models\CharacterUser;
use Seatplus\Auth\Models\User;
use Seatplus\Eveapi\Events\CharacterEnteredDoomheim;

beforeEach(function () {
    // A second connection, because a parallel listener has to see the account and commit while the tested one is running.
    config()->set('database.connections.parallel', config('database.connections.'.config('database.default')));
    DB::connection('parallel')->statement("set lock_timeout = '100ms'");

    $this->owner_id = DB::connection('parallel')->table('users')->insertGetId(['main_character_id' => 1, 'active' => true]);
    DB::connection('parallel')->table('character_users')->insert(array_map(fn (int $character_id): array => [
        'user_id' => $this->owner_id, 'character_id' => $character_id, 'character_owner_hash' => 'hash',
    ], [1, 2, 3]));
});

afterEach(function () {
    // The tested listener has locked the account until its transaction ends.
    DB::rollBack(0);
    DB::connection('parallel')->table('users')->where('id', $this->owner_id)->delete();
    DB::purge('parallel');
});

it('keeps the other characters of the account from being moved in parallel', function () {
    $error = null;
    User::creating(function () use (&$error): void {
        $error = rescue(
            fn () => DB::connection('parallel')->table('character_users')->where('character_id', 1)->delete(),
            fn (Throwable $exception) => $exception->getMessage(),
            report: false,
        );
    });

    new ReactOnCharacterEnteredDoomheim()->handle(new CharacterEnteredDoomheim(2));

    expect($error)->toContain('lock timeout')
        ->and(CharacterUser::find(2)->user_id)->not->toBe($this->owner_id);
});

it('replaces a main character that a parallel listener has just set', function () {
    User::retrieved(function (User $user): void {
        if ($user->main_character_id !== 1) {
            return;
        }
        DB::connection('parallel')->table('users')->where('id', $user->id)->update(['main_character_id' => 2]);
        DB::connection('parallel')->table('character_users')->where('character_id', 1)->delete();
    });

    new ReactOnCharacterEnteredDoomheim()->handle(new CharacterEnteredDoomheim(2));

    expect(User::find($this->owner_id)->main_character_id)->toBe(3)
        ->and(CharacterUser::find(2)->user)->main_character_id->toBe(2)->active->toBeFalse();
});
