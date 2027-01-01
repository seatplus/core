<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Sleep;
use Seatplus\Auth\Models\CharacterUser;
use Seatplus\Auth\Models\User;
use Seatplus\Eveapi\Models\Application;
use Seatplus\Eveapi\Models\Assets\Asset;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Contacts\Contact;
use Seatplus\Eveapi\Models\Recruitment\ApplicationLogs;
use Seatplus\Eveapi\Models\RefreshToken;
use Seatplus\Eveapi\Models\Universe\Location;
use Seatplus\Web\Models\Employment\Employment;
use Seatplus\Web\Models\ManualLocation;
use Seatplus\Web\Models\Recruitment\ApplicationGroupMember;
use Seatplus\Web\Models\Recruitment\ApplicationRoundReview;

const ERASE_CONFIRMATION = 'Erase this data? You cannot undo this.';

function eraseUser(User $user, array $characters = [], array $account = [], array $records = [], ?bool $confirm = true)
{
    $name = $user->characters()->first()->name;

    $command = test()->artisan('seatplus:user:erase')
        ->expectsSearch('Whose data do you want to erase?', (string) $user->id, $name, [
            $user->id => "#{$user->id}: {$user->characters()->get()->implode('name', ', ')}",
        ])
        ->expectsQuestion('Which data of the characters do you want to erase?', $characters)
        ->expectsQuestion('Which data of the account do you want to erase?', $account)
        ->expectsQuestion('Which records of the corporations do you want to erase?', $records);

    return $confirm === null ? $command : $command->expectsConfirmation(ERASE_CONFIRMATION, $confirm ? 'yes' : 'no');
}

function applicationOf(User|CharacterInfo $applicant, string $status = 'open', bool $hasComment = false): Application
{
    $application = Application::factory()->create([
        'applicationable_type' => $applicant::class,
        'applicationable_id' => $applicant->getKey(),
        'status' => $status,
    ]);

    if ($hasComment) {
        ApplicationLogs::query()->create([
            'application_id' => $application->id,
            'causer_type' => User::class,
            'causer_id' => User::query()->value('id'),
            'type' => 'comment',
            'comment' => 'Internal remark',
        ]);
    }

    return $application;
}

function useRealQueue(): void
{
    app()->forgetInstance('queue');
    Queue::clearResolvedInstance('queue');
}

beforeEach(function () {
    Sleep::fake(syncWithCarbon: true);

    $this->other_user = Event::fakeFor(fn () => User::factory()->create());

    foreach ([$this->test_character, $this->other_user->characters->first()] as $character) {
        Event::fakeFor(function () use ($character) {
            Asset::factory()->create(['assetable_id' => $character->character_id, 'assetable_type' => CharacterInfo::class]);
            Contact::factory()->create(['contactable_id' => $character->character_id, 'contactable_type' => CharacterInfo::class]);
        });
    }
});

afterEach(fn () => $this->travelBack());

it('erases the selected data with the token and keeps the rest', function () {
    Cache::store('file')->put('esi-response', 'private');

    eraseUser($this->test_user, characters: ['assets'])
        ->expectsOutputToContain('Backups still contain the data')
        ->expectsOutputToContain('The selected data was erased.')
        ->expectsOutputToContain('A new login imports the data again')
        ->assertSuccessful();

    $otherCharacterId = $this->other_user->characters->first()->character_id;

    expect(Asset::query()->pluck('assetable_id')->all())->toBe([$otherCharacterId])
        ->and(Contact::query()->count())->toBe(2)
        ->and(RefreshToken::withTrashed()->pluck('character_id')->all())->toBe([$otherCharacterId])
        ->and(User::query()->count())->toBe(2)
        ->and(Cache::store('file')->has('esi-response'))->toBeFalse();
});

it('erases the data of every character of the user', function () {
    $secondCharacter = Event::fakeFor(fn () => CharacterUser::factory()->create(['user_id' => $this->test_user->id]))->character;
    Event::fakeFor(fn () => Asset::factory()->create(['assetable_id' => $secondCharacter->character_id, 'assetable_type' => CharacterInfo::class]));

    eraseUser($this->test_user, characters: ['assets'])->assertSuccessful();

    expect(Asset::query()->count())->toBe(1);
});

it('erases nothing without confirmation', function () {
    eraseUser($this->test_user, characters: ['assets'], account: ['account'], confirm: false)
        ->expectsOutputToContain('Nothing was erased.')
        ->assertSuccessful();

    expect(Asset::query()->count())->toBe(2)
        ->and(User::query()->count())->toBe(2);
});

it('needs a terminal', function () {
    $this->artisan('seatplus:user:erase', ['--no-interaction' => true])
        ->expectsOutputToContain('needs a terminal')
        ->assertFailed();
});

it('needs a selection', function () {
    eraseUser($this->test_user, confirm: null)
        ->expectsOutputToContain('You have not selected anything to erase')
        ->run();

    expect(User::query()->count())->toBe(2);
});

it('erases an account, and a new account can have the same main character', function () {
    Event::fakeFor(fn () => eraseUser($this->test_user, account: ['account'])->assertSuccessful());

    expect(User::query()->pluck('id')->all())->toBe([$this->other_user->id])
        ->and(Asset::query()->count())->toBe(2);

    $user = Event::fakeFor(fn () => User::factory()->create(['main_character_id' => $this->test_character->character_id]));

    expect($user->exists)->toBeTrue();
});

it('keeps the token if only records are erased', function () {
    Employment::factory()->create(['subject_id' => $this->test_user->id]);
    Employment::factory()->create(['subject_id' => $this->other_user->id]);

    eraseUser($this->test_user, records: ['employments'])
        ->doesntExpectOutputToContain('A new login imports the data again')
        ->assertSuccessful();

    expect(Employment::query()->pluck('subject_id')->all())->toBe([$this->other_user->id])
        ->and(RefreshToken::query()->whereKey($this->test_character->character_id)->exists())->toBeTrue();
});

describe('suggested names of locations', function () {
    test('must be erased with the account', function () {
        ManualLocation::factory()->create(['user_id' => $this->test_user->id]);

        $this->artisan('seatplus:user:erase')
            ->expectsSearch('Whose data do you want to erase?', (string) $this->test_user->id, $this->test_character->name, [
                $this->test_user->id => "#{$this->test_user->id}: {$this->test_character->name}",
            ])
            ->expectsQuestion('Which data of the characters do you want to erase?', [])
            ->expectsQuestion('Which data of the account do you want to erase?', ['account'])
            ->expectsOutputToContain('The suggested names belong to the account')
            ->run();

        expect(User::query()->count())->toBe(2);
    });

    test('leave an accepted location unresolved', function () {
        $suggestion = ManualLocation::factory()->create(['user_id' => $this->test_user->id, 'selected' => true]);
        $otherSuggestion = ManualLocation::factory()->create(['user_id' => $this->other_user->id]);
        $location = Location::query()->create([
            'location_id' => $suggestion->location_id,
            'locatable_id' => $suggestion->id,
            'locatable_type' => ManualLocation::class,
        ]);

        eraseUser($this->test_user, account: ['account', 'suggestions'])->assertSuccessful();

        expect(ManualLocation::query()->pluck('id')->all())->toBe([$otherSuggestion->id])
            ->and($location->refresh()->locatable_id)->toBeNull()
            ->and(User::query()->whereKey($this->test_user->id)->exists())->toBeFalse();
    });
});

describe('recruitment records', function () {
    test('are erased with everything that belongs to them', function () {
        $application = applicationOf($this->test_user, 'accepted', hasComment: true);
        $characterApplication = applicationOf($this->test_character, 'open', hasComment: true);
        ApplicationRoundReview::factory()->create(['application_id' => $application->id, 'causer_id' => $this->other_user->id]);
        ApplicationGroupMember::factory()->create(['application_id' => $characterApplication->id]);
        $employment = Employment::factory()->create(['subject_id' => $this->test_user->id, 'application_id' => $application->id]);
        $otherApplication = applicationOf($this->other_user, 'accepted', hasComment: true);

        eraseUser($this->test_user, records: ['applications'])->assertSuccessful();

        expect(Application::query()->pluck('id')->all())->toBe([(string) $otherApplication->id])
            ->and(ApplicationLogs::query()->pluck('application_id')->all())->toBe([(string) $otherApplication->id])
            ->and(ApplicationRoundReview::query()->count())->toBe(0)
            ->and(ApplicationGroupMember::query()->count())->toBe(0)
            ->and($employment->refresh()->application_id)->toBeNull()
            ->and(User::query()->count())->toBe(2);
    });

    test('move to the main character if only the account is erased', function () {
        $application = applicationOf($this->test_user, 'rejected', hasComment: true);
        $employment = Employment::factory()->create(['subject_id' => $this->test_user->id]);

        eraseUser($this->test_user, account: ['account'])
            ->expectsOutputToContain('Decided applications stay with the main character')
            ->assertSuccessful();

        expect($application->refresh())
            ->applicationable_type->toBe(CharacterInfo::class)
            ->applicationable_id->toBe($this->test_user->main_character_id)
            ->and($employment->refresh())
            ->subject_type->toBe(CharacterInfo::class)
            ->subject_id->toBe($this->test_user->main_character_id)
            ->and(ApplicationLogs::query()->count())->toBe(1);
    });

    test('move to another character if the user has no main character', function () {
        $application = applicationOf($this->test_user, 'rejected');
        $this->test_user->forceFill(['main_character_id' => null])->save();

        eraseUser($this->test_user, account: ['account'])->assertSuccessful();

        expect($application->refresh()->applicationable_id)->toBe($this->test_character->character_id);
    });

    test('without a reaction are withdrawn with the account', function () {
        applicationOf($this->test_user);

        eraseUser($this->test_user, account: ['account'])->assertSuccessful();

        expect(Application::query()->count())->toBe(0);
    });

    test('block the account while a recruiter reviews an application', function () {
        applicationOf($this->test_user, 'open', hasComment: true);

        eraseUser($this->test_user, account: ['account'], confirm: null)
            ->expectsOutputToContain('A recruiter has reacted to an open application')
            ->run();

        expect(User::query()->count())->toBe(2);
    });

    test('roll everything back if a recruiter reacts at the last moment', function () {
        $application = applicationOf($this->test_user);
        Sleep::whenFakingSleep(fn () => ApplicationLogs::query()->firstOrCreate([
            'application_id' => $application->id,
            'causer_type' => User::class,
            'causer_id' => $this->other_user->id,
            'type' => 'comment',
            'comment' => 'Hello',
        ]));

        expect(fn () => eraseUser($this->test_user, characters: ['assets'], account: ['account'])->run())
            ->toThrow(RuntimeException::class, 'A recruiter has reacted');

        expect(User::query()->count())->toBe(2)
            ->and(Asset::query()->count())->toBe(2)
            ->and(Queue::isPaused('redis', 'default'))->toBeFalse();
    });
});

describe('running jobs', function () {
    beforeEach(function () {
        useRealQueue();
        $this->redis = Redis::connection();
        $this->redis->zadd('queues:default:reserved', now()->addHour()->timestamp, 'job');
    });

    afterEach(fn () => $this->redis->del('queues:default:reserved'));

    test('finish before the data is erased, and only the paused queues resume', function () {
        Queue::pause('redis', 'low');
        $pausedWhileWaiting = null;

        Sleep::whenFakingSleep(function () use (&$pausedWhileWaiting) {
            $pausedWhileWaiting ??= Queue::isPaused('redis', 'high') && Queue::isPaused('redis', 'default') && Asset::query()->count() === 2;
            $this->redis->del('queues:default:reserved');
        });

        eraseUser($this->test_user, characters: ['assets'])->assertSuccessful();

        expect($pausedWhileWaiting)->toBeTrue()
            ->and(Asset::query()->count())->toBe(1)
            ->and(Queue::isPaused('redis', 'high'))->toBeFalse()
            ->and(Queue::isPaused('redis', 'default'))->toBeFalse()
            ->and(Queue::isPaused('redis', 'low'))->toBeTrue();
    });

    test('stop the command if they do not finish in time', function () {
        eraseUser($this->test_user, characters: ['assets'])
            ->expectsOutputToContain('Jobs are still running. Nothing was erased')
            ->assertFailed();

        expect(Asset::query()->count())->toBe(2)
            ->and(Queue::isPaused('redis', 'default'))->toBeFalse();
    });
});
