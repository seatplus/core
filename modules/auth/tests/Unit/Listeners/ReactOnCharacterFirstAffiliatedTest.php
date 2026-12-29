<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Queue;
use Seatplus\Auth\Enums\RoleType;
use Seatplus\Auth\Jobs\UserRoleSync;
use Seatplus\Auth\Models\AccessControl\RoleMembership;
use Seatplus\Auth\Models\CharacterUser;
use Seatplus\Auth\Models\Permissions\Role;
use Seatplus\Auth\Models\User;
use Seatplus\EsiClient\EsiClient;
use Seatplus\EsiSchema\Contracts\EsiRawResponse;
use Seatplus\Eveapi\Events\CharacterFirstAffiliated;
use Seatplus\Eveapi\Jobs\Character\CharacterAffiliationJob;
use Seatplus\Eveapi\Jobs\Character\CharacterInfoJob;
use Seatplus\Eveapi\Models\Character\CharacterAffiliation;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;
use Seatplus\Eveapi\Models\RefreshToken;

const NEW_CHARACTER_ID = 90000001;

beforeEach(function () {
    $this->corporation_id = $this->test_character->corporation_id;
    $this->role = Role::query()->create(['name' => 'role', 'type' => RoleType::AUTOMATIC]);
    RoleMembership::create(['role_id' => $this->role->id, 'entity_type' => CorporationInfo::class, 'entity_id' => $this->corporation_id]);

    $this->new_user = User::create(['main_character_id' => NEW_CHARACTER_ID, 'active' => true]);
    CharacterUser::create(['user_id' => $this->new_user->id, 'character_id' => NEW_CHARACTER_ID, 'character_owner_hash' => 'hash']);
    RefreshToken::factory()->create(['character_id' => NEW_CHARACTER_ID]);
});

function pullFromEsi(CharacterInfoJob|CharacterAffiliationJob $job, array|object $data): void
{
    $esi = Mockery::mock(EsiClient::class);
    $esi->shouldReceive('assertScope')->andReturnNull();
    $esi->shouldReceive('invoke')->andReturn(new EsiRawResponse(data: $data, isCachedLoad: false, pages: 1, rateLimitRemaining: null));
    app()->instance(EsiClient::class, $esi);

    app()->call([$job, 'handle']);
}

function pullNewCharacterInfo(): void
{
    pullFromEsi(new CharacterInfoJob(NEW_CHARACTER_ID), (object) [
        'name' => 'New Character', 'birthday' => '2026-01-01T00:00:00Z', 'gender' => 'male', 'race_id' => 1, 'bloodline_id' => 1,
    ]);
}

function pullNewCharacterAffiliation(int $corporation_id): void
{
    pullFromEsi(new CharacterAffiliationJob(NEW_CHARACTER_ID), [(object) ['character_id' => NEW_CHARACTER_ID, 'corporation_id' => $corporation_id]]);
}

function runQueuedUserRoleSync(): void
{
    Queue::assertPushedOn('high', UserRoleSync::class);
    Queue::pushed(UserRoleSync::class)->sole()->handle();
}

it('gives a new user the role as soon as the first login has loaded the corporation', function () {
    new UserRoleSync($this->new_user)->handle();
    expect($this->new_user->fresh()->hasRole($this->role))->toBeFalse();

    pullNewCharacterInfo();
    Queue::assertNotPushed(UserRoleSync::class);

    pullNewCharacterAffiliation($this->corporation_id);
    runQueuedUserRoleSync();

    expect($this->new_user->fresh()->hasRole($this->role))->toBeTrue();
});

it('gives a new user the role if the affiliation was known before the first login', function () {
    CharacterAffiliation::factory()->create(['character_id' => NEW_CHARACTER_ID, 'corporation_id' => $this->corporation_id, 'alliance_id' => null]);
    new UserRoleSync($this->new_user)->handle();
    expect($this->new_user->fresh()->hasRole($this->role))->toBeFalse();

    pullNewCharacterInfo();
    runQueuedUserRoleSync();

    expect($this->new_user->fresh()->hasRole($this->role))->toBeTrue();
});

it('ignores a character without a user', function () {
    event(new CharacterFirstAffiliated(90000002));

    Queue::assertNotPushed(UserRoleSync::class);
});
