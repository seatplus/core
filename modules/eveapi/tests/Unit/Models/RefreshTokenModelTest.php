<?php

use Illuminate\Support\Facades\Event;
use Seatplus\Eveapi\Jobs\Seatplus\Batch\CharacterBatchJob;
use Seatplus\Eveapi\Jobs\Seatplus\UpdateCharacter;
use Seatplus\Eveapi\Jobs\Universe\ResolveLocationJob;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;
use Seatplus\Eveapi\Models\RefreshToken;

it('has character relationship', function () {
    expect($this->test_character->refreshToken->character)->toBeInstanceOf(CharacterInfo::class);
});

it('has corporation relationship', function () {
    expect($this->test_character->refreshToken->corporation)->toBeInstanceOf(CorporationInfo::class);
});

it('finds tokens that carry any of the given scopes', function () {
    RefreshToken::query()->delete();
    [$assets, $mail, $both] = Event::fakeFor(fn () => [
        RefreshToken::factory()->scopes(['assets'])->create(),
        RefreshToken::factory()->scopes(['mail'])->create(),
        RefreshToken::factory()->scopes(['assets', 'mail'])->create(),
    ]);
    $find = fn (string|array $scopes) => RefreshToken::query()->withScope($scopes)->pluck('character_id')->all();

    expect($find('assets'))->toEqualCanonicalizing([$assets->character_id, $both->character_id])
        ->and($find(['assets', 'mail']))->toHaveCount(3)->toContain($mail->character_id)
        ->and($find('asset'))->toBe([])
        ->and($find([]))->toBe([]);
});

it('hides the refresh token from every serialisation', function (Closure $serialise) {
    $refreshToken = $this->test_character->refreshToken;
    $output = $serialise($refreshToken);

    expect($output)->not->toContain($refreshToken->refresh_token)
        ->not->toContain($refreshToken->getRawOriginal('refresh_token'));
})->with([
    'array' => [fn (RefreshToken $token) => var_export($token->toArray(), true)],
    'json' => [fn (RefreshToken $token) => $token->toJson()],
    'character with its token' => [fn (RefreshToken $token) => CharacterInfo::with('refreshToken')->find($token->character_id)->toJson()],
    'UpdateCharacter' => [fn (RefreshToken $token) => serialize(new UpdateCharacter($token))],
    'CharacterBatchJob' => [fn (RefreshToken $token) => serialize(new CharacterBatchJob($token->character_id))],
    'ResolveLocationJob' => [fn (RefreshToken $token) => serialize(new ResolveLocationJob(1, $token))],
]);
