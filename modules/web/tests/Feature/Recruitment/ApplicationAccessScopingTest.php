<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Seatplus\Auth\Models\AccessControl\RoleMembership;
use Seatplus\Auth\Models\CharacterUser;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Auth\Models\Permissions\Role;
use Seatplus\Auth\Models\User;
use Seatplus\Eveapi\Enums\EveapiPermission;
use Seatplus\Eveapi\Jobs\Seatplus\UpdateCharacter;
use Seatplus\Eveapi\Models\Alliance\AllianceInfo;
use Seatplus\Eveapi\Models\Application;
use Seatplus\Eveapi\Models\Assets\Asset;
use Seatplus\Eveapi\Models\BatchUpdate;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Contracts\Contract;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;
use Seatplus\Web\Http\Middleware\CheckAffiliationForApplication;
use Seatplus\Web\Models\Recruitment\Enlistment;
use Seatplus\Web\Services\Recruitment\ApplicationGroupService;
use Seatplus\Web\Tests\TestCase;

/**
 * Access scoping for the application review routes — the two properties that must hold for every route
 * behind CheckAffiliationForApplication (get.application, review.application, comment.application and,
 * since #1661, impersonate.recruit):
 *
 *  1. corporation scoping — a recruiter reaches only applicants who applied to a corporation they
 *     recruit for (#1661: impersonation used to skip this entirely);
 *  2. retention — a decision ends access to the applicant's character data, with no grace period
 *     (#1662: the middleware used to have no status filter at all).
 *
 * Deliberately non-superuser throughout: superusers bypass the middleware, so they prove nothing here.
 * The helpers at the bottom are local to this file so it can be run on its own.
 */
beforeEach(function () {
    $this->secondary_user = Event::fakeFor(fn () => User::factory()->create());
    $this->secondary_character = $this->secondary_user->characters->first();

    // createRoleViaHttp($this, $this->superuser) defaults its actor to $this->superuser, which TestCase does not seed.
    $this->superuser = Event::fakeFor(function () {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::findOrCreate('superuser'));

        return $user;
    });
});

test('a recruiter cannot impersonate an applicant to a corporation they are not affiliated with', function () {
    openPostingForTestUser($this, $this->superuser);
    applyAsSecondary($this);

    $application = Application::first();
    expect($application)->status->toBe('open');

    $outsider = recruiterForTheirOwnCorporation($this, $this->superuser);

    $this->actingAs($outsider)
        ->post(route('impersonate.recruit', ['application_id' => $application->id]))
        ->assertForbidden()
        ->assertSessionMissing('impersonation_origin');
});

// A decoy application_id in the query string or body must not replace the one in the URL.

test('a recruiter cannot impersonate across corporations by posting a decoy application_id', function () {
    openPostingForTestUser($this, $this->superuser);
    applyAsSecondary($this);
    $application = Application::first();

    $outsider = recruiterForTheirOwnCorporation($this, $this->superuser);
    $decoy = openApplicationTo($outsider->characters->first()->corporation->corporation_id);

    $this->actingAs($outsider)
        ->post(route('impersonate.recruit', ['application_id' => $application->id]), ['application_id' => $decoy->id])
        ->assertForbidden()
        ->assertSessionMissing('impersonation_origin');

    $this->assertAuthenticatedAs($outsider);
});

test('a recruiter cannot impersonate across corporations with a decoy application_id in the query string', function () {
    openPostingForTestUser($this, $this->superuser);
    applyAsSecondary($this);
    $application = Application::first();

    $outsider = recruiterForTheirOwnCorporation($this, $this->superuser);
    $decoy = openApplicationTo($outsider->characters->first()->corporation->corporation_id);

    $this->actingAs($outsider)
        ->post(route('impersonate.recruit', ['application_id' => $application->id]).'?application_id='.$decoy->id)
        ->assertForbidden()
        ->assertSessionMissing('impersonation_origin');

    $this->assertAuthenticatedAs($outsider);
});

test('a recruiter cannot inspect across corporations with a decoy application_id in the query string', function () {
    openPostingForTestUser($this, $this->superuser);
    applyAsSecondary($this);
    $application = Application::first();

    $outsider = recruiterForTheirOwnCorporation($this, $this->superuser);
    $decoy = openApplicationTo($outsider->characters->first()->corporation->corporation_id);

    $this->actingAs($outsider)
        ->get(route('get.application', ['application_id' => $application->id]).'?application_id='.$decoy->id)
        ->assertForbidden();
});

test('a recruiter cannot comment across corporations by posting a decoy application_id', function () {
    openPostingForTestUser($this, $this->superuser);
    applyAsSecondary($this);
    $application = Application::first();

    $outsider = recruiterForTheirOwnCorporation($this, $this->superuser);
    $decoy = openApplicationTo($outsider->characters->first()->corporation->corporation_id);

    $this->actingAs($outsider)
        ->put(route('comment.application', ['application_id' => $application->id]), [
            'application_id' => $decoy->id,
            'comment' => 'not my corporation',
        ])
        ->assertForbidden();
});

test('a recruiter still reaches an application they are affiliated with', function () {
    $outsider = recruiterForTheirOwnCorporation($this, $this->superuser);
    $own = openApplicationTo($outsider->characters->first()->corporation->corporation_id);

    $this->actingAs($outsider)
        ->get(route('get.application', ['application_id' => $own->id]))
        ->assertOk();
});

test('a recruiter cannot inspect an applicant to a corporation they are not affiliated with', function () {
    openPostingForTestUser($this, $this->superuser);
    applyAsSecondary($this);

    $application = Application::first();

    $outsider = recruiterForTheirOwnCorporation($this, $this->superuser);

    $this->actingAs($outsider)
        ->get(route('get.application', ['application_id' => $application->id]))
        ->assertForbidden();
});

test('rejecting an application ends the recruiter access to the applicant data', function () {
    openPostingForTestUser($this, $this->superuser);
    applyAsSecondary($this);

    $application = Application::first();

    // While open the affiliated recruiter reaches the full inspection page.
    $this->actingAs($this->test_user)
        ->get(route('get.application', ['application_id' => $application->id]))
        ->assertOk();

    decideAsTestUser($this, $application, 'rejected');

    expect($application->refresh())->status->toBe('rejected');

    $this->actingAs($this->test_user)
        ->get(route('get.application', ['application_id' => $application->id]))
        ->assertForbidden();
});

test('accepting an application ends the recruiter access to the applicant data', function () {
    openPostingForTestUser($this, $this->superuser);
    applyAsSecondary($this);

    $application = Application::first();

    $this->actingAs($this->test_user)
        ->get(route('get.application', ['application_id' => $application->id]))
        ->assertOk();

    decideAsTestUser($this, $application, 'accepted');

    expect($application->refresh())->status->toBe('accepted');

    $this->actingAs($this->test_user)
        ->get(route('get.application', ['application_id' => $application->id]))
        ->assertForbidden();
});

test('a decided application can no longer be impersonated', function () {
    openPostingForTestUser($this, $this->superuser);
    applyAsSecondary($this);

    $application = Application::first();

    decideAsTestUser($this, $application, 'accepted');

    $this->actingAs($this->test_user)
        ->post(route('impersonate.recruit', ['application_id' => $application->id]))
        ->assertForbidden()
        ->assertSessionMissing('impersonation_origin');
});

test('the details of an applicant on the character pages close with the decision', function (string $decision) {
    openPostingForTestUser($this, $this->superuser);
    applyAsSecondary($this);
    $contract = Contract::factory()->create();
    $this->secondary_character->contracts()->attach($contract->contract_id);
    $url = route('contract.details', ['character_id' => $this->secondary_character->character_id, 'contract_id' => $contract->contract_id]);

    $this->actingAs($this->test_user)->get($url)->assertOk();

    // Deliberately without flushing the cache.
    Application::first()->update(['status' => $decision]);

    $this->actingAs($this->test_user)->get($url)->assertForbidden();
})->with(['accepted', 'rejected']);

test('a decision ends the running impersonation with the next request', function (Closure $end) {
    openPostingForTestUser($this, $this->superuser);
    applyAsSecondary($this);
    $application = Application::first();

    $this->actingAs($this->test_user)
        ->post(route('impersonate.recruit', ['application_id' => $application->id]))
        ->assertRedirect(route('home'));
    $this->get(route('home'));
    $this->assertAuthenticatedAs($this->secondary_user);

    $end($application);

    $this->get(route('home'))
        ->assertRedirect(route('recruitment.reviews'))
        ->assertSessionHas('warning')
        ->assertSessionMissing(['impersonation_origin', 'impersonation_application', 'route']);
    $this->assertAuthenticatedAs($this->test_user);
})->with([
    'accepted' => fn (Application $application) => $application->update(['status' => 'accepted']),
    'rejected' => fn (Application $application) => $application->update(['status' => 'rejected']),
    'withdrawn' => fn (Application $application) => $application->delete(),
]);

test('a superuser who applies cannot be impersonated', function () {
    openPostingForTestUser($this, $this->superuser);
    applyAsSecondary($this);
    $this->secondary_user->givePermissionTo('superuser');
    $application = Application::first();

    $this->actingAs($this->test_user)
        ->get(route('get.application', ['application_id' => $application->id]))
        ->assertInertia(fn (Assert $page) => $page->where('can_impersonate', false));
    $this->actingAs($this->test_user)
        ->post(route('impersonate.recruit', ['application_id' => $application->id]))
        ->assertForbidden()
        ->assertSessionMissing('impersonation_origin');
    $this->assertAuthenticatedAs($this->test_user);
});

test('an applicant who administrates access control groups cannot be impersonated', function () {
    openPostingForTestUser($this, $this->superuser);
    applyAsSecondary($this);
    $this->secondary_user->givePermissionTo(Permission::findOrCreate('administrate access control groups'));
    $application = Application::first();

    $this->actingAs($this->test_user)
        ->get(route('get.application', ['application_id' => $application->id]))
        ->assertInertia(fn (Assert $page) => $page->where('can_impersonate', false));
    $this->actingAs($this->test_user)
        ->post(route('impersonate.recruit', ['application_id' => $application->id]))
        ->assertForbidden()
        ->assertSessionMissing('impersonation_origin');
    $this->assertAuthenticatedAs($this->test_user);
});

test('an applicant who moderates an access control group cannot be impersonated', function () {
    openPostingForTestUser($this, $this->superuser);
    applyAsSecondary($this);
    RoleMembership::query()->create([
        'role_id' => Role::create(['name' => 'Moderated Group'])->id,
        'entity_type' => User::class,
        'entity_id' => $this->secondary_user->id,
        'can_moderate' => true,
    ]);
    $application = Application::first();

    $this->actingAs($this->test_user)
        ->get(route('get.application', ['application_id' => $application->id]))
        ->assertInertia(fn (Assert $page) => $page->where('can_impersonate', false));
    $this->actingAs($this->test_user)
        ->post(route('impersonate.recruit', ['application_id' => $application->id]))
        ->assertForbidden()
        ->assertSessionMissing('impersonation_origin');
    $this->assertAuthenticatedAs($this->test_user);
});

test('an EVE login during an impersonation adds no character to the applicant', function () {
    openPostingForTestUser($this, $this->superuser);
    applyAsSecondary($this);
    impersonateApplicant($this, Application::first());

    $socialiteUser = (new SocialiteUser)->setToken('token')->setRefreshToken('refresh-token')->setExpiresIn(1200);
    $socialiteUser->map(['character_id' => 95_725_047, 'character_owner_hash' => 'hash-of-the-recruiter']);
    $socialiteUser->user = ['scp' => []];
    $provider = Mockery::mock(Provider::class);
    $provider->shouldReceive('user')->andReturn($socialiteUser);
    Socialite::shouldReceive('driver')->with('eveonline')->andReturn($provider);

    $response = $this->withSession(['sso_scopes' => []])->get(route('auth.eve.callback'));

    expect(CharacterUser::query()->where('character_id', 95_725_047)->exists())->toBeFalse();
    $response->assertCookieMissing(auth()->guard()->getRecallerName())
        ->assertRedirect(route('home'))
        ->assertSessionHas('error', trans('web::auth.sso_while_impersonating'));
    $this->assertAuthenticatedAs($this->secondary_user);
});

test('an EVE login cannot be started during an impersonation', function (Closure $url) {
    openPostingForTestUser($this, $this->superuser);
    applyAsSecondary($this);
    impersonateApplicant($this, Application::first());

    $this->get($url($this->secondary_character))
        ->assertRedirect(route('home'))
        ->assertSessionHas('error', trans('web::auth.sso_while_impersonating'));
})->with([
    'add a character' => fn (CharacterInfo $character) => route('auth.eve'),
    'step up' => fn (CharacterInfo $character) => route('auth.eve.step_up', ['character_id' => $character->character_id, 'add_scopes' => 'esi-search.search_structures.v1']),
]);

test('a logout after the decision logs the recruiter out', function () {
    openPostingForTestUser($this, $this->superuser);
    applyAsSecondary($this);
    $application = Application::first();
    impersonateApplicant($this, $application);

    $application->update(['status' => 'accepted']);

    $this->post(route('logout'))->assertSessionMissing('impersonation_origin');
    $this->assertGuest();
});

test('a background request after the decision gets no data and leaves the end to the next page', function () {
    openPostingForTestUser($this, $this->superuser);
    applyAsSecondary($this);
    $application = Application::first();
    impersonateApplicant($this, $application);

    $application->update(['status' => 'rejected']);

    $this->getJson(route('home'))
        ->assertForbidden()
        ->assertSessionHas('impersonation_origin');
    $this->get(route('home'))
        ->assertRedirect(route('recruitment.reviews'))
        ->assertSessionHas('warning');
    $this->assertAuthenticatedAs($this->test_user);
});

test('an applicant cannot be impersonated with a GET request', function () {
    openPostingForTestUser($this, $this->superuser);
    applyAsSecondary($this);

    $application = Application::first();
    expect($application)->status->toBe('open');

    $this->actingAs($this->test_user)
        ->get(route('impersonate.recruit', ['application_id' => $application->id]))
        ->assertMethodNotAllowed()
        ->assertSessionMissing('impersonation_origin');

    $this->assertAuthenticatedAs($this->test_user);
});

test('an applicant cannot be impersonated while already impersonating', function () {
    openPostingForTestUser($this, $this->superuser);
    applyAsSecondary($this);

    $application = Application::first();
    $origin = Event::fakeFor(fn () => User::factory()->create());

    $this->actingAs($this->test_user)
        ->withSession(['impersonation_origin' => $origin, 'route' => route('home')])
        ->post(route('impersonate.recruit', ['application_id' => $application->id]))
        ->assertForbidden()
        ->assertSessionHas('impersonation_origin', fn (User $user) => $user->is($origin));

    $this->assertAuthenticatedAs($this->test_user);
});

test('a decided application can no longer be commented on', function () {
    openPostingForTestUser($this, $this->superuser);
    applyAsSecondary($this);

    $application = Application::first();

    decideAsTestUser($this, $application, 'rejected');

    $this->actingAs($this->test_user)
        ->put(route('comment.application', ['application_id' => $application->id]), ['comment' => 'after the fact'])
        ->assertForbidden();
});

test('an intermediate stage decision keeps the application open and inspectable', function () {
    openPostingForTestUser($this, $this->superuser);

    // A second round: the engine only writes a terminal status when accepting on the *final* round, so
    // the first acceptance must leave the application open — and therefore still reachable.
    Enlistment::query()
        ->findOrFail($this->test_character->corporation->corporation_id)
        ->reviewRounds()
        ->create(['position' => 1, 'label' => 'Senior', 'role_id' => null]);

    applyAsSecondary($this);

    $application = Application::first();

    decideAsTestUser($this, $application, 'accepted');

    expect($application->refresh())->status->toBe('open');

    $this->actingAs($this->test_user)
        ->get(route('get.application', ['application_id' => $application->id]))
        ->assertOk();

    // The final round closes it, and access ends with it.
    decideAsTestUser($this, $application, 'accepted');

    expect($application->refresh())->status->toBe('accepted');

    $this->actingAs($this->test_user)
        ->get(route('get.application', ['application_id' => $application->id]))
        ->assertForbidden();
});

// A recruiter is routinely responsible for more than one corporation — a main corp plus sister corps
// (an alt/mining branch, a holding corp). Affiliation scoping expresses that directly, so tightening
// impersonation onto it does not narrow anyone's legitimate reach. These two pin that down.

test('an alliance affiliated recruiter reaches an application to a sister corporation', function () {
    $alliance = AllianceInfo::factory()->create();

    // The sister corp — in the alliance, unrelated to any corporation the recruiter is a member of.
    // Membership is irrelevant here: the role's alliance affiliation is what grants the reach.
    $sisterCorporation = CorporationInfo::factory()->create(['alliance_id' => $alliance->alliance_id]);
    Enlistment::query()->create(['corporation_id' => $sisterCorporation->corporation_id, 'type' => 'user']);

    $application = openApplicationTo($sisterCorporation->corporation_id);

    // Affiliated at ALLIANCE level: AffiliationResolver expands that to every member corporation.
    createRoleViaHttp($this, $this->superuser,
        roleName: 'alliance-recruiter',
        affiliations: [
            [
                'entity_id' => $alliance->alliance_id,
                'entity_type' => 'alliance',
                'affiliation_type' => 'allowed',
            ],
        ],
        member: $this->test_user,
        permissions: ['can accept or deny applications'],
    );

    cache()->flush();

    $this->actingAs($this->test_user->refresh())
        ->get(route('get.application', ['application_id' => $application->id]))
        ->assertOk();

    $this->actingAs($this->test_user->refresh())
        ->post(route('impersonate.recruit', ['application_id' => $application->id]))
        ->assertRedirect(route('home'));
});

test('a recruiter reaches applications to sister corporations that share no alliance', function () {
    // The sister/sub corp is often NOT in the recruiter's alliance — a separate holding or alt corp,
    // or one in no alliance at all. Affiliation scoping covers that too: the role simply lists each
    // corporation. Deliberately one corp per distinct alliance plus one with none, so nothing here
    // can pass by way of a shared alliance.
    $corporations = [
        CorporationInfo::factory()->create(['alliance_id' => AllianceInfo::factory()->create()->alliance_id]),
        CorporationInfo::factory()->create(['alliance_id' => AllianceInfo::factory()->create()->alliance_id]),
        CorporationInfo::factory()->create(['alliance_id' => null]),
    ];

    expect(collect($corporations)->pluck('alliance_id')->unique())->toHaveCount(3);

    $applications = [];

    foreach ($corporations as $corporation) {
        Enlistment::query()->create(['corporation_id' => $corporation->corporation_id, 'type' => 'user']);
        $applications[] = openApplicationTo($corporation->corporation_id);
    }

    createRoleViaHttp($this, $this->superuser,
        roleName: 'multi-corp-recruiter',
        affiliations: array_map(fn (CorporationInfo $corporation): array => [
            'entity_id' => $corporation->corporation_id,
            'entity_type' => 'corporation',
            'affiliation_type' => 'allowed',
        ], $corporations),
        member: $this->test_user,
        permissions: ['can accept or deny applications'],
    );

    cache()->flush();

    foreach ($applications as $application) {
        $this->actingAs($this->test_user->refresh())
            ->get(route('get.application', ['application_id' => $application->id]))
            ->assertOk();
    }
});

describe('the items of a location', function () {
    beforeEach(function () {
        $this->recruiter = recruiterForTheirOwnCorporation($this, $this->superuser);
        $this->corporation_id = $this->recruiter->characters->first()->corporation->corporation_id;

        foreach ([$this->recruiter->characters->first(), $this->secondary_character] as $character) {
            Asset::factory()->create([
                'assetable_id' => $character->character_id,
                'location_id' => 60_000_001,
                'root_location_id' => 60_000_001,
            ]);
        }

        $this->applyWith = fn (User|CharacterInfo $applicant, ?int $corporation_id = null): Application => Application::factory()->create([
            'corporation_id' => $corporation_id ?? $this->corporation_id,
            'applicationable_type' => $applicant::class,
            'applicationable_id' => $applicant->getKey(),
            'status' => 'open',
        ]);

        $this->getItems = fn (Application $application, array $query = []) => $this->actingAs($this->recruiter)
            ->getJson(route('get.application.location', ['application_id' => $application->id, 'location_id' => 60_000_001, ...$query]));
    });

    test('are those of the applicant and not of the recruiter', function (string $kind) {
        $application = ($this->applyWith)($kind === 'user' ? $this->secondary_user : $this->secondary_character);

        ($this->getItems)($application)
            ->assertOk()
            ->assertJsonPath('data.*.owner_id', [$this->secondary_character->character_id]);
    })->with(['user', 'character']);

    test('cover every character of a grouped application', function () {
        $covered = Event::fakeFor(fn () => User::factory()->create())->characters->first();
        Asset::factory()->create([
            'assetable_id' => $covered->character_id,
            'location_id' => 60_000_001,
            'root_location_id' => 60_000_001,
        ]);
        $applications = collect([$this->secondary_character, $covered])->map(fn (CharacterInfo $character) => ($this->applyWith)($character));
        (new ApplicationGroupService)->create($applications->pluck('id')->all());

        ($this->getItems)($applications->first())
            ->assertOk()
            ->assertJsonPath('meta.total', 2);
    });

    test('ignore character_ids from the request', function () {
        ($this->getItems)(($this->applyWith)($this->secondary_user), ['character_ids' => [$this->recruiter->characters->first()->character_id]])
            ->assertOk()
            ->assertJsonPath('data.*.owner_id', [$this->secondary_character->character_id]);
    });

    test('are narrowed by the watchlist', function () {
        $watched = Asset::factory()->create([
            'assetable_id' => $this->secondary_character->character_id,
            'location_id' => 60_000_001,
            'root_location_id' => 60_000_001,
            'item_id' => 100,
            'root_item_id' => 100,
            'type_id' => 1,
        ]);

        ($this->getItems)(($this->applyWith)($this->secondary_user), ['types' => [1]])
            ->assertOk()
            ->assertJsonPath('data.*.item_id', [$watched->item_id]);
    });

    test('are forbidden for a corporation the recruiter does not recruit for', function () {
        ($this->getItems)(($this->applyWith)($this->secondary_user, $this->test_character->corporation->corporation_id))
            ->assertForbidden();
    });

    test('are forbidden once the application is decided', function (string $status) {
        $application = ($this->applyWith)($this->secondary_user);
        $application->update(['status' => $status]);

        ($this->getItems)($application)->assertForbidden();
    })->with(['accepted', 'rejected']);
});

describe('the details of a container and a contract', function () {
    beforeEach(function () {
        $this->recruiter = recruiterForTheirOwnCorporation($this, $this->superuser);
        $this->application = Application::factory()->create([
            'corporation_id' => $this->recruiter->characters->first()->corporation->corporation_id,
            'applicationable_type' => User::class,
            'applicationable_id' => $this->secondary_user->getKey(),
            'status' => 'open',
        ]);

        $this->containerOf = function (CharacterInfo $character): Asset {
            $container = Asset::factory()->create(['assetable_id' => $character->character_id]);
            Asset::factory()->create(['assetable_id' => $character->character_id, 'location_id' => $container->item_id]);

            return $container;
        };
        $this->contractOf = function (CharacterInfo $character): Contract {
            $contract = Contract::factory()->create();
            $character->contracts()->attach($contract->contract_id);

            return $contract;
        };
        $this->open = fn (string $route, array $parameters) => $this->actingAs($this->recruiter)
            ->getJson(route($route, ['application_id' => $this->application->id, ...$parameters]));
    });

    test('are shown for the applicant', function () {
        $container = ($this->containerOf)($this->secondary_character);
        $contract = ($this->contractOf)($this->secondary_character);

        ($this->open)('get.application.item', ['item_id' => $container->item_id])
            ->assertOk()
            ->assertJsonPath('*.item_id', [$container->item_id])
            ->assertJsonCount(1, '0.content');
        ($this->open)('get.application.contract', ['contract_id' => $contract->contract_id])
            ->assertOk()
            ->assertJsonPath('*.contract_id', [$contract->contract_id]);
    });

    test('are empty for a character who did not apply', function () {
        $container = ($this->containerOf)($this->test_character);
        $contract = ($this->contractOf)($this->test_character);

        ($this->open)('get.application.item', ['item_id' => $container->item_id])->assertOk()->assertExactJson([]);
        ($this->open)('get.application.contract', ['contract_id' => $contract->contract_id])->assertOk()->assertExactJson([]);
    });

    test('are forbidden once the application is decided', function () {
        $container = ($this->containerOf)($this->secondary_character);
        $contract = ($this->contractOf)($this->secondary_character);
        $this->application->update(['status' => 'rejected']);

        ($this->open)('get.application.item', ['item_id' => $container->item_id])->assertForbidden();
        ($this->open)('get.application.contract', ['contract_id' => $contract->contract_id])->assertForbidden();
    });
});

describe('the update of a character', function () {
    beforeEach(function () {
        $this->recruiter = recruiterForTheirOwnCorporation($this, $this->superuser);
        $this->application = Application::factory()->create([
            'corporation_id' => $this->recruiter->characters->first()->corporation->corporation_id,
            'applicationable_type' => User::class,
            'applicationable_id' => $this->secondary_user->getKey(),
            'status' => 'open',
        ]);
        Queue::fake();

        $this->assertUpdateStatus = function (CharacterInfo $character, int $status): void {
            BatchUpdate::query()->create(['batchable_id' => $character->character_id, 'batchable_type' => CharacterInfo::class]);
            $parameters = ['application_id' => $this->application->id, 'character_id' => $character->character_id];

            $this->actingAs($this->recruiter)->getJson(route('get.batch_update', $parameters))->assertStatus($status);
            $this->actingAs($this->recruiter)->postJson(route('dispatch.batch_update', $parameters))->assertStatus($status);
            Queue::assertPushed(UpdateCharacter::class, $status === 200 ? 1 : 0);
        };
    });

    test('is available for the applicant', function () {
        ($this->assertUpdateStatus)($this->secondary_character, 200);
    });

    test('is not available for a character who did not apply', function () {
        ($this->assertUpdateStatus)($this->test_character, 404);
    });

    test('is forbidden for a corporation the recruiter does not recruit for', function () {
        $this->application->update(['corporation_id' => $this->test_character->corporation->corporation_id]);

        ($this->assertUpdateStatus)($this->secondary_character, 403);
    });

    test('is forbidden once the application is decided', function (string $status) {
        $this->application->update(['status' => $status]);

        ($this->assertUpdateStatus)($this->secondary_character, 403);
    })->with(['accepted', 'rejected']);
});

// Helpers

/**
 * Affiliate test_user with their own corporation, give them the recruiter permissions and open a
 * whole-account posting there. PostingController::open seeds a single round (position 0, no control
 * group), so one acceptance settles the application unless more rounds are added.
 */
function openPostingForTestUser(TestCase $case, User $actor): void
{
    createRoleViaHttp($case, $actor,
        roleName: 'test',
        affiliations: [
            [
                'entity_id' => $case->test_character->corporation->corporation_id,
                'entity_type' => 'corporation',
                'affiliation_type' => 'allowed',
            ],
        ],
        member: $case->test_user,
        permissions: ['can open or close corporations for recruitment', 'can accept or deny applications'],
    );

    $case->actingAs($case->test_user)
        ->post(route('recruitment.posting.open'), [
            'corporation_id' => $case->test_character->corporation->corporation_id,
            'type' => 'user',
        ])->assertRedirect();

    $case->test_user = $case->test_user->refresh();
    cache()->flush();
}

function applyAsSecondary(TestCase $case): void
{
    $case->actingAs($case->secondary_user)
        ->post(route('post.application'), [
            'corporation_id' => $case->test_character->corporation->corporation_id,
        ])->assertRedirect();
}

/**
 * A recruiter holding the review permission, but affiliated with their own corporation rather than the
 * one applied to — the cross-corporation case.
 */
function recruiterForTheirOwnCorporation(TestCase $case, User $actor): User
{
    $outsider = Event::fakeFor(fn () => User::factory()->create());
    $outsiderCorporationId = $outsider->characters->first()->corporation->corporation_id;

    // Guard the fixture: factory corporations are random, and the test is meaningless if they collide.
    expect($outsiderCorporationId)->not->toBe($case->test_character->corporation->corporation_id);

    createRoleViaHttp($case, $actor,
        roleName: 'outside-recruiter',
        affiliations: [
            [
                'entity_id' => $outsiderCorporationId,
                'entity_type' => 'corporation',
                'affiliation_type' => 'allowed',
            ],
        ],
        member: $outsider,
        permissions: ['can accept or deny applications'],
    );

    cache()->flush();

    return $outsider->refresh();
}

function decideAsTestUser(TestCase $case, Application $application, string $decision): void
{
    $case->actingAs($case->test_user)
        ->post(route('review.application', ['application_id' => $application->id]), [
            'decision' => $decision,
            'explanation' => 'Some reason',
        ])
        ->assertRedirect(route('recruitment.reviews'));
}

function impersonateApplicant(TestCase $test, Application $application): void
{
    $test->actingAs($test->test_user)
        ->post(route('impersonate.recruit', ['application_id' => $application->id]))
        ->assertRedirect(route('home'));
    $test->get(route('home'));
    $test->assertAuthenticatedAs($test->secondary_user);
}

/** An open whole-account application to $corporationId, by a fresh applicant. */
function openApplicationTo(int $corporationId): Application
{
    $applicant = Event::fakeFor(fn () => User::factory()->create());

    return Application::factory()->create([
        'corporation_id' => $corporationId,
        'applicationable_type' => User::class,
        'applicationable_id' => $applicant->getKey(),
        'status' => 'open',
    ]);
}

it('builds the middleware string', function (EveapiPermission|string $permission, string $name) {
    expect(CheckAffiliationForApplication::using($permission))->toBe("Seatplus\Web\Http\Middleware\CheckAffiliationForApplication:{$name}");
})->with([
    'enum' => [EveapiPermission::ReviewApplications, 'can accept or deny applications'],
    'string' => ['view example plugin', 'view example plugin'],
]);
