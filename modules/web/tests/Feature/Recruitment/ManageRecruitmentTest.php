<?php

use Inertia\Testing\AssertableInertia as Assert;
use Seatplus\Auth\Http\Middleware\CheckAuthorization;
use Seatplus\Eveapi\Models\Alliance\AllianceInfo;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;
use Seatplus\Eveapi\Models\SsoScopes;
use Seatplus\Web\Models\Recruitment\Enlistment;
use Seatplus\Web\Models\Recruitment\EnlistmentReviewRound;

beforeEach(function () {
    assignPermission($this->test_user, 'superuser');
    cache()->flush();
});

it('renders the manage workspace with the manageable postings', function () {
    $corp = CorporationInfo::factory()->create();
    Enlistment::query()->create(['corporation_id' => $corp->corporation_id, 'type' => 'user']);

    $this->actingAs($this->test_user)
        ->get(route('recruitment.manage'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Recruitment/Manage/Index')
            ->has('postings', 1)
            ->has('postings.0.required_scopes')
            ->has('controlGroups')
            ->has('availableScopes')
        );
});

it('exposes the requirement level of the corporation SSO scopes', function () {
    $corp = CorporationInfo::factory()->create();
    Enlistment::query()->create(['corporation_id' => $corp->corporation_id, 'type' => 'user']);
    SsoScopes::factory()->create([
        'morphable_id' => $corp->corporation_id,
        'morphable_type' => CorporationInfo::class,
        'type' => 'user',
        'selected_scopes' => ['esi-assets.read_assets.v1'],
    ]);

    $this->actingAs($this->test_user)
        ->get(route('recruitment.manage'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('postings.0.required_scopes_type', 'user')
        );
});

it('opens a posting and seeds a default review stage', function () {
    $corp = CorporationInfo::factory()->create();

    $this->actingAs($this->test_user)
        ->post(route('recruitment.posting.open'), ['corporation_id' => $corp->corporation_id, 'type' => 'user'])
        ->assertRedirect();

    expect(Enlistment::query()->find($corp->corporation_id))->not->toBeNull()
        ->and(EnlistmentReviewRound::query()->where('corporation_id', $corp->corporation_id)->pluck('label')->all())->toBe(['Open']);
});

it('replaces the review stages of a posting', function () {
    $corp = CorporationInfo::factory()->create();
    Enlistment::query()->create(['corporation_id' => $corp->corporation_id, 'type' => 'user']);
    EnlistmentReviewRound::factory()->create(['corporation_id' => $corp->corporation_id, 'position' => 0, 'label' => 'Open']);

    $this->actingAs($this->test_user)
        ->put(route('recruitment.posting.save', $corp->corporation_id), [
            'stages' => [
                ['label' => 'Screen', 'role_id' => null],
                ['label' => 'Final', 'role_id' => null],
            ],
        ])
        ->assertRedirect();

    expect(EnlistmentReviewRound::query()->where('corporation_id', $corp->corporation_id)->orderBy('position')->pluck('label')->all())
        ->toBe(['Screen', 'Final']);
});

it('creates the corporation required SSO scopes with the default type when none exist yet', function () {
    $corp = CorporationInfo::factory()->create();
    Enlistment::query()->create(['corporation_id' => $corp->corporation_id, 'type' => 'user']);
    EnlistmentReviewRound::factory()->create(['corporation_id' => $corp->corporation_id, 'position' => 0, 'label' => 'Open']);

    $this->actingAs($this->test_user)
        ->put(route('recruitment.posting.save', $corp->corporation_id), [
            'stages' => [['label' => 'Open', 'role_id' => null]],
            'selected_scopes' => ['esi-assets.read_assets.v1'],
        ])
        ->assertRedirect();

    $scopes = SsoScopes::query()
        ->where('morphable_id', $corp->corporation_id)
        ->where('morphable_type', CorporationInfo::class)
        ->first();

    expect($scopes)->not->toBeNull()
        ->and($scopes->type)->toBe('default')
        ->and($scopes->morphable_type)->toBe(CorporationInfo::class)
        ->and($scopes->selected_scopes)->toContain('esi-assets.read_assets.v1');
});

// Regression test for #1665: the posting screen used to hardcode 'default', downgrading a stricter
// 'user' requirement and dropping the corporation's members out of member compliance.
it('preserves the configured requirement level when a posting is saved', function () {
    $corp = CorporationInfo::factory()->create();
    Enlistment::query()->create(['corporation_id' => $corp->corporation_id, 'type' => 'user']);
    EnlistmentReviewRound::factory()->create(['corporation_id' => $corp->corporation_id, 'position' => 0, 'label' => 'Open']);
    SsoScopes::factory()->create([
        'morphable_id' => $corp->corporation_id,
        'morphable_type' => CorporationInfo::class,
        'type' => 'user',
        'selected_scopes' => ['esi-assets.read_assets.v1'],
    ]);

    $this->actingAs($this->test_user)
        ->put(route('recruitment.posting.save', $corp->corporation_id), [
            'stages' => [['label' => 'Open', 'role_id' => null]],
            'selected_scopes' => ['esi-skills.read_skills.v1'],
        ])
        ->assertRedirect();

    $scopes = SsoScopes::query()
        ->where('morphable_id', $corp->corporation_id)
        ->where('morphable_type', CorporationInfo::class)
        ->first();

    expect($scopes->type)->toBe('user')
        ->and($scopes->selected_scopes)->toBe(['esi-skills.read_skills.v1']);
});

it('leaves the corporation SSO scopes untouched when the request omits the selection', function () {
    $corp = CorporationInfo::factory()->create();
    Enlistment::query()->create(['corporation_id' => $corp->corporation_id, 'type' => 'user']);
    EnlistmentReviewRound::factory()->create(['corporation_id' => $corp->corporation_id, 'position' => 0, 'label' => 'Open']);
    SsoScopes::factory()->create([
        'morphable_id' => $corp->corporation_id,
        'morphable_type' => CorporationInfo::class,
        'type' => 'user',
        'selected_scopes' => ['esi-assets.read_assets.v1'],
    ]);

    $this->actingAs($this->test_user)
        ->put(route('recruitment.posting.save', $corp->corporation_id), [
            'stages' => [['label' => 'Open', 'role_id' => null]],
        ])
        ->assertRedirect();

    $scopes = SsoScopes::query()
        ->where('morphable_id', $corp->corporation_id)
        ->where('morphable_type', CorporationInfo::class)
        ->first();

    expect($scopes)->not->toBeNull()
        ->and($scopes->type)->toBe('user')
        ->and($scopes->selected_scopes)->toBe(['esi-assets.read_assets.v1']);
});

it('removes only the corporations own SSO scopes when the selection is cleared', function () {
    $corp = CorporationInfo::factory()->create();
    Enlistment::query()->create(['corporation_id' => $corp->corporation_id, 'type' => 'user']);
    EnlistmentReviewRound::factory()->create(['corporation_id' => $corp->corporation_id, 'position' => 0, 'label' => 'Open']);
    SsoScopes::factory()->create([
        'morphable_id' => $corp->corporation_id,
        'morphable_type' => CorporationInfo::class,
        'type' => 'default',
        'selected_scopes' => ['esi-assets.read_assets.v1'],
    ]);
    // An alliance sharing the corporation's id must not be collateral damage.
    SsoScopes::factory()->create([
        'morphable_id' => $corp->corporation_id,
        'morphable_type' => AllianceInfo::class,
        'type' => 'user',
        'selected_scopes' => ['esi-skills.read_skills.v1'],
    ]);

    $this->actingAs($this->test_user)
        ->put(route('recruitment.posting.save', $corp->corporation_id), [
            'stages' => [['label' => 'Open', 'role_id' => null]],
            'selected_scopes' => [],
        ])
        ->assertRedirect();

    expect(SsoScopes::query()->where('morphable_id', $corp->corporation_id)->where('morphable_type', CorporationInfo::class)->exists())->toBeFalse()
        ->and(SsoScopes::query()->where('morphable_id', $corp->corporation_id)->where('morphable_type', AllianceInfo::class)->exists())->toBeTrue();
});

it('closes a posting and cascades its stages', function () {
    $corp = CorporationInfo::factory()->create();
    Enlistment::query()->create(['corporation_id' => $corp->corporation_id, 'type' => 'user']);
    EnlistmentReviewRound::factory()->create(['corporation_id' => $corp->corporation_id, 'position' => 0, 'label' => 'Open']);

    $this->actingAs($this->test_user)
        ->delete(route('recruitment.posting.close', $corp->corporation_id))
        ->assertRedirect();

    expect(Enlistment::query()->find($corp->corporation_id))->toBeNull()
        ->and(EnlistmentReviewRound::query()->where('corporation_id', $corp->corporation_id)->count())->toBe(0);
});

it('manages only the postings of the corporation of the recruitment permission', function () {
    [$corp, $other] = CorporationInfo::factory()->count(2)->create();

    foreach ([$corp, $other] as $owner) {
        Enlistment::query()->create(['corporation_id' => $owner->corporation_id, 'type' => 'user']);
    }

    $recruiter = userWithPermissionsPerCorporation($this, $this->test_user, [
        'can open or close corporations for recruitment' => $corp->corporation_id,
        'can accept or deny applications' => $other->corporation_id,
    ]);

    $this->actingAs($recruiter)
        ->get(route('recruitment.manage'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('postings', 1)
            ->where('postings.0.corporation_id', $corp->corporation_id));
    $this->delete(route('recruitment.posting.close', $corp->corporation_id))->assertRedirect();

    // Without the route check, only the controller can refuse the other corporation.
    $this->withoutMiddleware(CheckAuthorization::class)
        ->delete(route('recruitment.posting.close', $other->corporation_id))
        ->assertForbidden();

    expect(Enlistment::query()->pluck('corporation_id')->all())->toBe([$other->corporation_id]);
});
