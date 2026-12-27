<?php

use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Seatplus\Auth\Models\CharacterUser;
use Seatplus\Auth\Models\User;

beforeEach(function () {
    // A second connection, because the parallel login has to commit while the tested one is still running.
    config()->set('database.connections.parallel', config('database.connections.'.config('database.default')));
    DB::connection('parallel')->statement("set lock_timeout = '5s'");

    $this->socialite_user = createSocialiteUser(scopes: config('eveapi.scopes.minimum'));
    $this->character_id = $this->socialite_user->attributes['character_id'];

    $provider = Mockery::mock(Provider::class);
    $provider->shouldReceive('user')->andReturn($this->socialite_user);
    Socialite::shouldReceive('driver')->with('eveonline')->andReturn($provider);

    $this->owner_id = null;
    $this->previous_owner_id = null;
    $this->commit_parallel_login = function (): void {
        $this->owner_id ??= DB::connection('parallel')->transaction(function ($connection): int {
            $connection->table('users')->where('id', $this->previous_owner_id)->update(['main_character_id' => null]);
            $connection->table('character_users')->where('user_id', $this->previous_owner_id)->delete();

            $user_id = $connection->table('users')->insertGetId(['main_character_id' => $this->character_id]);
            $connection->table('character_users')->insert([
                'user_id' => $user_id,
                'character_id' => $this->character_id,
                'character_owner_hash' => $this->socialite_user->attributes['character_owner_hash'],
            ]);

            return $user_id;
        });
    };
});

afterEach(function () {
    // The tested login has locked the row of the owner until its transaction ends.
    DB::rollBack(0);
    DB::connection('parallel')->table('users')->whereIn('id', [$this->owner_id, $this->previous_owner_id])->delete();
    DB::purge('parallel');
});

it('logs in the owner when a parallel login creates the same character first', function () {
    User::creating($this->commit_parallel_login);

    $this->get(route('auth.eve.callback'))->assertRedirect()->assertSessionHas('success');

    expect($this->owner_id)->not->toBeNull()
        ->and(auth()->id())->toBe($this->owner_id)
        ->and(User::pluck('id')->all())->toEqualCanonicalizing([$this->test_user->id, $this->owner_id])
        ->and(CharacterUser::where('character_id', $this->character_id)->sole()->user_id)->toBe($this->owner_id);
});

it('logs in the owner when a user adds a character that a parallel login creates first', function () {
    CharacterUser::creating($this->commit_parallel_login);
    session(['sso_scopes' => config('eveapi.scopes.minimum')]);

    $this->actingAs($this->test_user)->get(route('auth.eve.callback'))->assertRedirect('/')->assertSessionHas('success');

    expect($this->owner_id)->not->toBeNull()
        ->and(auth()->id())->toBe($this->owner_id)
        ->and(CharacterUser::where('character_id', $this->character_id)->sole()->user_id)->toBe($this->owner_id)
        ->and($this->test_user->characterUsers()->count())->toBe(1);
});

it('logs in the new owner when a parallel login takes over a transferred character first', function () {
    $this->previous_owner_id = DB::connection('parallel')->table('users')->insertGetId(['main_character_id' => $this->character_id]);
    DB::connection('parallel')->table('character_users')->insert([
        'user_id' => $this->previous_owner_id,
        'character_id' => $this->character_id,
        'character_owner_hash' => 'previous owner',
    ]);
    User::updating($this->commit_parallel_login);
    session(['sso_scopes' => config('eveapi.scopes.minimum')]);

    $this->actingAs($this->test_user)->get(route('auth.eve.callback'))->assertRedirect('/')->assertSessionHas('success');

    expect($this->owner_id)->not->toBeNull()
        ->and(auth()->id())->toBe($this->owner_id)
        ->and(CharacterUser::where('character_id', $this->character_id)->sole()->user_id)->toBe($this->owner_id)
        ->and($this->test_user->characterUsers()->count())->toBe(1);
});

it('keeps the next main character from being transferred in parallel', function () {
    $this->previous_owner_id = DB::connection('parallel')->table('users')->insertGetId(['main_character_id' => $this->character_id]);
    DB::connection('parallel')->table('character_users')->insert([
        ['user_id' => $this->previous_owner_id, 'character_id' => $this->character_id, 'character_owner_hash' => 'previous owner'],
        ['user_id' => $this->previous_owner_id, 'character_id' => 1, 'character_owner_hash' => 'previous owner'],
    ]);
    DB::connection('parallel')->statement("set lock_timeout = '100ms'");
    $error = null;
    User::updating(function () use (&$error): void {
        $error ??= rescue(
            fn () => DB::connection('parallel')->table('character_users')->where('character_id', 1)->delete(),
            fn (Throwable $exception) => $exception->getMessage(),
            report: false,
        );
    });

    $this->get(route('auth.eve.callback'))->assertRedirect()->assertSessionHas('success');

    expect($error)->toContain('lock timeout')
        ->and(User::find($this->previous_owner_id)->main_character_id)->toBe(1);
});

it('replaces a main character that a parallel transfer has just set', function () {
    $this->previous_owner_id = DB::connection('parallel')->table('users')->insertGetId(['main_character_id' => 1]);
    DB::connection('parallel')->table('character_users')->insert(array_map(fn (int $character_id): array => [
        'user_id' => $this->previous_owner_id, 'character_id' => $character_id, 'character_owner_hash' => 'previous owner',
    ], [1, 2, $this->character_id]));
    $transferred = false;
    User::retrieved(function (User $user) use (&$transferred): void {
        if ($transferred || $user->id !== $this->previous_owner_id) {
            return;
        }
        $transferred = true;
        DB::connection('parallel')->table('users')->where('id', $user->id)->update(['main_character_id' => $this->character_id]);
        DB::connection('parallel')->table('character_users')->where('character_id', 1)->delete();
    });

    session(['sso_scopes' => config('eveapi.scopes.minimum')]);
    // Not a guest, because the retry after a second account with this main character would hide the error.
    $this->actingAs($this->test_user)->get(route('auth.eve.callback'))->assertRedirect('/')->assertSessionHas('success');

    expect($transferred)->toBeTrue()
        ->and(User::find($this->previous_owner_id)->main_character_id)->toBe(2);
});
