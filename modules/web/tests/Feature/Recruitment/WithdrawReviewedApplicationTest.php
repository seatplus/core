<?php

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Seatplus\Auth\Models\CharacterUser;
use Seatplus\Auth\Models\User;
use Seatplus\Eveapi\Models\Application;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;
use Seatplus\Eveapi\Models\Recruitment\ApplicationLogs;
use Seatplus\Web\Models\Recruitment\ApplicationGroupMember;
use Seatplus\Web\Models\Recruitment\Enlistment;
use Seatplus\Web\Services\Recruitment\ApplicationGroupService;

const WITHDRAW_NOTICE = 'A recruiter is already working on this application, so you can no longer withdraw it.';

beforeEach(function () {
    $this->corporation = CorporationInfo::factory()->create();
    $this->recruiter = Event::fakeFor(fn () => User::factory()->create());
});

function fileApplication(User|CharacterInfo $applicant, string $status = 'open', ?int $corporationId = null): Application
{
    return Application::query()->create([
        'corporation_id' => $corporationId ?? test()->corporation->corporation_id,
        'applicationable_type' => $applicant::class,
        'applicationable_id' => $applicant->getKey(),
        'status' => $status,
    ]);
}

/** @return array{0: Application, 1: Application} */
function fileGroupedApplication(): array
{
    $alt = CharacterUser::factory()->make();
    test()->test_user->characterUsers()->save($alt);
    test()->test_user->load('characters');

    $applications = [
        fileApplication(test()->test_character),
        fileApplication(CharacterInfo::query()->findOrFail($alt->character_id)),
    ];
    (new ApplicationGroupService)->create(array_map(fn (Application $application) => (string) $application->id, $applications));

    return $applications;
}

function recruiterReacts(Application $application, string $type = 'comment'): void
{
    ApplicationLogs::query()->create([
        'application_id' => $application->id,
        'causer_type' => User::class,
        'causer_id' => test()->recruiter->id,
        'type' => $type,
        'comment' => 'Internal remark',
    ]);
}

dataset('withdraw paths', [
    'portal, whole account' => [fn () => fileApplication(test()->test_user), fn (Application $application) => route('recruitment.withdraw', $application->id)],
    'portal, character' => [fn () => fileApplication(test()->test_character), fn (Application $application) => route('recruitment.withdraw', $application->id)],
    'onboarding, whole account' => [fn () => fileApplication(test()->test_user), fn () => route('delete.user.application')],
    'onboarding, character' => [fn () => fileApplication(test()->test_character), fn () => route('delete.character.application', test()->test_character->character_id)],
]);

it('keeps an application a recruiter reacted to and explains why', function (Closure $file, Closure $url, string $type) {
    $application = $file();
    recruiterReacts($application, $type);

    $this->actingAs($this->test_user)
        ->from(route('recruitment.portal'))
        ->delete($url($application))
        ->assertRedirect(route('recruitment.portal'))
        ->assertSessionHas('warning', WITHDRAW_NOTICE)
        ->assertSessionMissing('success');

    expect(Application::query()->whereKey($application->id)->exists())->toBeTrue()
        ->and(ApplicationLogs::query()->count())->toBe(1);
})->with('withdraw paths')->with(['comment', 'decision']);

it('still withdraws an application nobody reacted to', function (Closure $file, Closure $url) {
    $application = $file();

    $this->actingAs($this->test_user)
        ->delete($url($application))
        ->assertRedirect()
        ->assertSessionHas('success')
        ->assertSessionMissing('warning');

    expect(Application::query()->whereKey($application->id)->exists())->toBeFalse();
})->with('withdraw paths');

it('locks the whole group after a reaction to any member', function (int $reactedTo, Closure $url) {
    $applications = fileGroupedApplication();
    recruiterReacts($applications[$reactedTo]);

    $this->actingAs($this->test_user)
        ->delete($url($applications[0]))
        ->assertSessionHas('warning', WITHDRAW_NOTICE);

    expect(Application::query()->count())->toBe(2)
        ->and(ApplicationGroupMember::query()->count())->toBe(2);
})->with([0, 1])->with([
    'portal' => [fn (Application $application) => route('recruitment.withdraw', $application->id)],
    'onboarding' => [fn () => route('delete.character.application', test()->test_character->character_id)],
]);

it('removes only the pulled character and its group row from an untouched group', function () {
    [$pulled, $kept] = fileGroupedApplication();

    $this->actingAs($this->test_user)
        ->delete(route('delete.character.application', $this->test_character->character_id))
        ->assertSessionHas('success');

    expect(Application::query()->pluck('id')->all())->toBe([(string) $kept->id])
        ->and(ApplicationGroupMember::query()->pluck('application_id')->all())->toBe([(string) $kept->id]);
});

it('deletes nothing if only one of several account applications is locked', function () {
    $reviewed = fileApplication($this->test_user);
    fileApplication($this->test_user, corporationId: CorporationInfo::factory()->create()->corporation_id);
    recruiterReacts($reviewed);

    $this->actingAs($this->test_user)
        ->delete(route('delete.user.application'))
        ->assertSessionHas('warning', WITHDRAW_NOTICE);

    expect(Application::query()->count())->toBe(2);
});

it('shows the notice if a comment is written during the withdrawal', function (Closure $file, Closure $url) {
    $application = $file();
    $isCommented = false;
    DB::listen(function (QueryExecuted $query) use ($application, &$isCommented) {
        // The comment commits just before the withdrawal gets its lock.
        if (! $isCommented && str_contains($query->sql, 'for update')) {
            $isCommented = true;
            recruiterReacts($application);
        }
    });

    $this->actingAs($this->test_user)
        ->delete($url($application))
        ->assertSessionHas('warning', WITHDRAW_NOTICE);

    expect($isCommented)->toBeTrue()
        ->and(Application::query()->whereKey($application->id)->exists())->toBeTrue();
})->with('withdraw paths');

it('leaves decided applications alone on the onboarding paths', function (string $status) {
    fileApplication($this->test_user, $status);
    fileApplication($this->test_character, $status);

    $this->actingAs($this->test_user)->delete(route('delete.user.application'))->assertSessionHas('success');
    $this->actingAs($this->test_user)
        ->delete(route('delete.character.application', $this->test_character->character_id))
        ->assertSessionHas('success');

    expect(Application::query()->count())->toBe(2);
})->with(['accepted', 'rejected']);

it('tells the portal that an application is locked, without the comment or its author', function () {
    Enlistment::query()->create(['corporation_id' => $this->corporation->corporation_id, 'type' => 'character']);
    [, $second] = fileGroupedApplication();

    $this->actingAs($this->test_user)
        ->get(route('recruitment.portal'))
        ->assertInertia(fn (Assert $page) => $page->where('myApplications.0.can_withdraw', true));

    recruiterReacts($second);

    $this->actingAs($this->test_user)
        ->get(route('recruitment.portal'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('myApplications.0.can_withdraw', false)
            ->where('pageTranslations.web::.recruitment.withdraw_locked', WITHDRAW_NOTICE))
        ->assertDontSee('Internal remark')
        ->assertDontSee($this->recruiter->mainCharacter->name);
});

it('explains the lock in German', function () {
    app()->setLocale('de');

    expect(trans('web::recruitment.withdraw_locked'))->toContain('zurückziehen');
});
