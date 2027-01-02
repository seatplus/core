<?php

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Seatplus\Auth\Http\Middleware\CheckAuthorization;
use Seatplus\Auth\Models\CharacterUser;
use Seatplus\Auth\Models\User;
use Seatplus\Eveapi\Models\Assets\Asset;
use Seatplus\Eveapi\Models\Character\CharacterAffiliation;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Character\CharacterRole;
use Seatplus\Eveapi\Models\Contracts\Contract;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;
use Seatplus\Eveapi\Models\Corporation\CorporationMemberTracking;
use Seatplus\Eveapi\Models\SsoScopes;
use Seatplus\Eveapi\Models\Universe\Location;
use Seatplus\Eveapi\Models\Universe\Station;
use Seatplus\Web\Models\Employment\Employment;
use Seatplus\Web\Models\Recruitment\Enlistment;

beforeEach(function () {
    assignPermission($this->test_user, 'superuser');
    cache()->flush();
});

it('lists only corporations that have SSO scopes configured', function () {
    $configured = $this->test_character->corporation;
    SsoScopes::factory()->create([
        'morphable_id' => $configured->corporation_id,
        'morphable_type' => CorporationInfo::class,
        'type' => 'default',
    ]);

    // Authorized (superuser) but no scopes → nothing to be compliant against → excluded.
    $unconfigured = CorporationInfo::factory()->create();

    $this->actingAs($this->test_user)
        ->get(route('employment.observe'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Employment/Index')
            ->where('corporations', fn (Collection $corporations) => $corporations->pluck('corporation_id')->contains($configured->corporation_id)
                && ! $corporations->pluck('corporation_id')->contains($unconfigured->corporation_id))
        );
});

it('exposes a corporation\'s members with compliance, activity and employment status as a deferred prop', function () {
    $corp = $this->test_character->corporation;

    // The corp must be observable (has SSO scopes) to appear on the index and get its members computed.
    // Pass a real array (the eveapi factory default is a JSON string, which the array cast would double-encode).
    SsoScopes::factory()->create([
        'morphable_id' => $corp->corporation_id,
        'morphable_type' => CorporationInfo::class,
        'type' => 'default',
        'selected_scopes' => ['esi-assets.read_assets.v1'],
    ]);

    CorporationMemberTracking::factory()->create([
        'corporation_id' => $corp->corporation_id,
        'character_id' => $this->test_character->character_id,
    ]);

    Employment::factory()->create([
        'corporation_id' => $corp->corporation_id,
        'subject_type' => User::class,
        'subject_id' => $this->test_user->getKey(),
    ]);

    // members is a deferred prop keyed by corporation_id — request it via a partial Inertia reload.
    $this->actingAs($this->test_user)
        ->get(route('employment.observe'), [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'Employment/Index',
            'X-Inertia-Partial-Data' => 'members',
        ])
        ->assertOk()
        ->assertJsonPath("props.members.{$corp->corporation_id}.0.id", $this->test_user->getKey())
        ->assertJsonPath("props.members.{$corp->corporation_id}.0.employment_status", 'active');
});

it('inspects a member with the shared review tabs', function () {
    $corp = $this->test_character->corporation;

    $this->actingAs($this->test_user)
        ->get(route('employment.observe.member', [$corp->corporation_id, $this->test_user->getKey()]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Employment/Inspect')
            ->has('recruit')
            ->has('watchlist')
            ->has('targetCorporation')
            ->has('pageTranslations.web::.wallet_journal.bounty')
        );
});

it('inspects a member against the watchlist of the corporation', function () {
    $corporation_id = $this->test_character->corporation->corporation_id;
    $character_id = $this->test_character->character_id;
    $enlistment = Enlistment::create(['corporation_id' => $corporation_id, 'type' => 'user']);

    $location = Location::factory()->for(Station::factory(), 'locatable')->create();
    $watched = Contract::factory()->create(['start_location_id' => $location->location_id]);
    $this->test_character->contracts()->attach([$watched->contract_id, Contract::factory()->create()->contract_id]);
    $enlistment->systems()->attach($location->locatable->system_id);

    $this->actingAs($this->test_user)
        ->get(route('employment.observe.member', [$corporation_id, $this->test_user->getKey()]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('watchlist.systems', [$location->locatable->system_id])
            ->missing("watchlist_contracts_{$character_id}")
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->has("watchlist_contracts_{$character_id}.data", 1)
                ->where("watchlist_contracts_{$character_id}.data.0.contract_id", $watched->contract_id)
            )
        );
});

describe('a director who observes a corporation', function () {
    beforeEach(function () {
        $this->test_user->permissions()->detach();
        $this->test_user->forgetCachedPermissions();

        CharacterRole::query()
            ->where('character_id', $this->test_character->character_id)
            ->update(['roles' => ['Director']]);

        $this->corporation_id = $this->test_character->corporation->corporation_id;
        $this->other_user = Event::fakeFor(fn () => User::factory()->create());
    });

    it('inspects a member of the corporation', function () {
        CharacterAffiliation::query()
            ->where('character_id', $this->other_user->characters->first()->character_id)
            ->update(['corporation_id' => $this->corporation_id]);

        $this->actingAs($this->test_user)
            ->get(route('employment.observe.member', [$this->corporation_id, $this->other_user->getKey()]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('recruit.id', $this->other_user->getKey())
                ->has('recruit.characters', 1)
            );
    });

    it('does not find a user without a character in the corporation', function () {
        $this->actingAs($this->test_user)
            ->get(route('employment.observe.member', [$this->corporation_id, $this->other_user->getKey()]))
            ->assertNotFound();
    });

    describe('and opens the details of a member', function () {
        beforeEach(function () {
            $this->member = $this->other_user->characters->first();
            CharacterAffiliation::query()
                ->where('character_id', $this->member->character_id)
                ->update(['corporation_id' => $this->corporation_id]);

            $this->elsewhere = CharacterUser::factory()->make();
            $this->other_user->characterUsers()->save($this->elsewhere);

            [$this->container, $this->contract, $this->foreignContainer, $this->foreignContract] = collect([$this->member->character_id, $this->elsewhere->character_id])
                ->flatMap(function (int $character_id): array {
                    $container = Asset::factory()->create(['assetable_id' => $character_id, 'assetable_type' => CharacterInfo::class]);
                    Asset::factory()->create(['assetable_id' => $character_id, 'assetable_type' => CharacterInfo::class, 'location_id' => $container->item_id]);
                    $contract = Contract::factory()->create();
                    CharacterInfo::findOrFail($character_id)->contracts()->attach($contract->contract_id);

                    return [$container, $contract];
                })->all();

            $this->open = fn (string $route, array $parameters, ?int $corporation_id = null) => $this->actingAs($this->test_user)
                ->getJson(route($route, [
                    'corporation_id' => $corporation_id ?? $this->corporation_id,
                    'user' => $this->other_user->getKey(),
                    ...$parameters,
                ]));
        });

        it('gets the content of a container and the contract', function () {
            ($this->open)('employment.observe.member.item', ['item_id' => $this->container->item_id])
                ->assertOk()
                ->assertJsonPath('*.item_id', [$this->container->item_id])
                ->assertJsonCount(1, '0.content');
            ($this->open)('employment.observe.member.contract', ['contract_id' => $this->contract->contract_id])
                ->assertOk()
                ->assertJsonPath('*.contract_id', [$this->contract->contract_id]);
        });

        it('gets nothing of a character in another corporation', function () {
            ($this->open)('employment.observe.member.item', ['item_id' => $this->foreignContainer->item_id])->assertOk()->assertExactJson([]);
            ($this->open)('employment.observe.member.contract', ['contract_id' => $this->foreignContract->contract_id])->assertOk()->assertExactJson([]);
        });

        it('gets nothing for a corporation the viewer may not observe', function () {
            $corporation_id = CharacterInfo::findOrFail($this->elsewhere->character_id)->corporation->corporation_id;

            ($this->open)('employment.observe.member.item', ['item_id' => $this->foreignContainer->item_id], $corporation_id)->assertForbidden();
            ($this->open)('employment.observe.member.contract', ['contract_id' => $this->foreignContract->contract_id], $corporation_id)->assertForbidden();
        });
    });

    describe('and opens a location of a member', function () {
        beforeEach(function () {
            $this->member = $this->other_user->characters->first();
            CharacterAffiliation::query()
                ->where('character_id', $this->member->character_id)
                ->update(['corporation_id' => $this->corporation_id]);

            $this->elsewhere = CharacterUser::factory()->make();
            $this->other_user->characterUsers()->save($this->elsewhere);

            foreach ([$this->test_character->character_id, $this->member->character_id, $this->elsewhere->character_id] as $character_id) {
                Asset::factory()->create([
                    'assetable_id' => $character_id,
                    'assetable_type' => CharacterInfo::class,
                    'location_id' => 60_000_001,
                    'root_location_id' => 60_000_001,
                ]);
            }

            $this->getItems = fn (int $corporation_id, array $query = []) => $this->actingAs($this->test_user)
                ->getJson(route('employment.observe.member.location', [
                    'corporation_id' => $corporation_id,
                    'user' => $this->other_user->getKey(),
                    'location_id' => 60_000_001,
                    ...$query,
                ]));
        });

        it('gets only the items of the characters in the corporation', function () {
            ($this->getItems)($this->corporation_id)
                ->assertOk()
                ->assertJsonPath('data.*.owner_id', [$this->member->character_id]);
        });

        it('gets nothing for a corporation the viewer may not observe', function () {
            ($this->getItems)(CharacterInfo::findOrFail($this->elsewhere->character_id)->corporation->corporation_id)
                ->assertForbidden();
        });

        it('gets nothing for a user without a character in the corporation', function () {
            CharacterAffiliation::query()
                ->where('character_id', $this->member->character_id)
                ->update(['corporation_id' => CorporationInfo::factory()->create()->corporation_id]);

            ($this->getItems)($this->corporation_id)->assertNotFound();
        });

        // CheckAuthorization accepts a single kind of id and the route already names the corporation.
        it('cannot name characters in the request', function () {
            ($this->getItems)($this->corporation_id, ['character_ids' => [$this->elsewhere->character_id]])
                ->assertForbidden();
        });
    });
});

it('lets a superuser inspect a user without a character in the corporation', function () {
    $other_user = Event::fakeFor(fn () => User::factory()->create());

    $this->actingAs($this->test_user)
        ->get(route('employment.observe.member', [$this->test_character->corporation->corporation_id, $other_user->getKey()]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('recruit.id', $other_user->getKey()));
});

it('observes only the corporation of the compliance permission', function () {
    $member = Event::fakeFor(fn () => User::factory()->create());
    $corporation_id = $member->characters->first()->corporation->corporation_id;
    $other_corporation_id = CorporationInfo::factory()->create()->corporation_id;

    foreach ([$corporation_id, $other_corporation_id] as $id) {
        SsoScopes::factory()->create(['morphable_id' => $id, 'morphable_type' => CorporationInfo::class, 'type' => 'default']);
    }

    $observer = userWithPermissionsPerCorporation($this, $this->test_user, [
        'view member compliance' => $corporation_id,
        'member compliance: review user' => $other_corporation_id,
    ]);

    $this->actingAs($observer)
        ->get(route('employment.observe'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('corporations', 1)
            ->where('corporations.0.corporation_id', $corporation_id));
    $this->get(route('employment.observe.member', [$corporation_id, $member->getKey()]))->assertOk();

    // Without the route check, only the controller can refuse the other corporation.
    $this->withoutMiddleware(CheckAuthorization::class)
        ->get(route('employment.observe.member', [$other_corporation_id, $member->getKey()]))
        ->assertForbidden();
});
