<?php

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;
use Seatplus\Eveapi\Models\Application;
use Seatplus\Eveapi\Models\Character\CharacterInfo;
use Seatplus\Eveapi\Models\Corporation\CorporationInfo;
use Seatplus\Eveapi\Models\Schedules;
use Seatplus\Web\Models\Recruitment\Enlistment;
use Seatplus\Web\Models\Recruitment\EnlistmentReviewRound;

beforeEach(function () {
    assignPermission($this->test_user, 'superuser');
    cache()->flush();
    $this->test_user->update(['locale' => 'de']);
    $this->actingAs($this->test_user);
});

it('confirms a deleted schedule in German', function () {
    $schedule = Schedules::query()->create(['job' => 'SomeJob', 'expression' => '0 * * * *']);

    $this->delete(route('schedules.delete', $schedule->id))->assertSessionHas('success', 'Gelöscht');
});

it('confirms a queued import of the static data in German', function () {
    Queue::fake();

    $this->post(route('schedules.sde-import'))->assertSessionHas('success', 'Import der statischen Daten ist in der Warteschlange');
});

it('names the first stage of a new posting in German', function () {
    $corporation = CorporationInfo::factory()->create();

    $this->post(route('recruitment.posting.open'), ['corporation_id' => $corporation->corporation_id, 'type' => 'user'])
        ->assertSessionHas('success', 'Ausschreibung geöffnet');

    expect(EnlistmentReviewRound::query()->sole()->label)->toBe('Offen');
});

it('explains a refused stage name in German', function (string $label, string $message) {
    $corporation = CorporationInfo::factory()->create();
    Enlistment::query()->create(['corporation_id' => $corporation->corporation_id, 'type' => 'user']);

    $this->put(route('recruitment.posting.save', $corporation->corporation_id), ['stages' => [['label' => $label]]])
        ->assertSessionHasErrors(['stages.0.label' => $message]);
})->with([
    'empty' => ['', 'Bitte gib der Stufe einen Namen.'],
    'too long' => [str_repeat('a', 256), 'Der Name der Stufe darf höchstens 255 Zeichen lang sein.'],
]);

it('confirms the decision about an application in German', function (string $decision, string $message) {
    $character = $this->test_character;
    $application = Application::query()->create([
        'corporation_id' => $character->corporation_id,
        'applicationable_type' => CharacterInfo::class,
        'applicationable_id' => $character->character_id,
    ]);

    $this->post(route('review.application', $application->id), ['decision' => $decision, 'explanation' => 'Some reason'])
        ->assertSessionHas('success', $message);
})->with([
    'accepted' => ['accepted', 'Charakter angenommen'],
    'rejected' => ['rejected', 'Charakter abgelehnt'],
]);

it('explains a missing explanation in German', function () {
    $this->post(route('review.application', 'any'), ['decision' => 'rejected'])
        ->assertSessionHasErrors(['explanation' => 'Bitte begründe die Ablehnung.']);
});

it('explains a missing comment in German', function () {
    $this->put(route('comment.application', 'any'), ['comment' => ''])
        ->assertSessionHasErrors(['comment' => 'Bitte gib einen Kommentar ein.']);
});

it('names a skipped SSO entity and the reason in German', function () {
    Bus::fake();

    $this->post(route('create.scopes'), [
        'selectedEntities' => [['id' => null, 'name' => 'Amok.', 'category' => 'corporation']],
        'selectedScopes' => ['esi-assets.read_assets.v1'],
        'type' => 'default',
    ])->assertSessionHas('error', 'Ein Teil der Auswahl konnte nicht gespeichert werden: Amok. (ID fehlt). Bitte wähle ihn noch einmal aus.');
});

it('explains a missing group name in German', function () {
    $this->post(route('acl.store'), ['name' => '', 'type' => 'manual'])
        ->assertSessionHasErrors(['name' => 'Bitte gib einen Namen ein.']);
});
