<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Seatplus\Eveapi\Models\Character\CharacterAffiliation;
use Seatplus\Eveapi\Models\Character\CharacterRole;
use Seatplus\Eveapi\Models\Contacts\Contact;
use Seatplus\Eveapi\Models\Contracts\Contract;
use Seatplus\Eveapi\Models\Killmails\Killmail;
use Seatplus\Eveapi\Models\RefreshToken;
use Seatplus\Eveapi\Models\Universe\Category;
use Seatplus\Eveapi\Models\Universe\Constellation;
use Seatplus\Eveapi\Models\Universe\Group;
use Seatplus\Eveapi\Models\Universe\Region;
use Seatplus\Eveapi\Models\Universe\System;
use Seatplus\Eveapi\Models\Universe\Type;

beforeEach(fn () => Event::fake());

/** @param class-string<Model> $model */
it('never repeats a key, even if faker repeats its values', function (string $model, string $key) {
    fake()->seed(1);
    $first = $model::factory()->create()->getAttribute($key);

    fake()->seed(1);
    $second = $model::factory()->make()->getAttribute($key);

    expect($second)->not->toBe($first);
})->with([
    [CharacterAffiliation::class, 'character_id'],
    [CharacterRole::class, 'character_id'],
    [Contact::class, 'contact_id'],
    [Contract::class, 'contract_id'],
    [Killmail::class, 'killmail_id'],
    [RefreshToken::class, 'character_id'],
    [Category::class, 'category_id'],
    [Constellation::class, 'constellation_id'],
    [Group::class, 'group_id'],
    [Region::class, 'region_id'],
    [System::class, 'system_id'],
    [Type::class, 'type_id'],
]);
