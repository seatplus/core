<?php

use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Seatplus\Auth\Models\Permissions\Permission;
use Seatplus\Eveapi\Jobs\Seatplus\SdeImportJob;
use Seatplus\Eveapi\Services\Sde\SdeClient;
use Seatplus\Eveapi\Services\Sde\SdeImportState;
use Seatplus\Eveapi\Services\Sde\SdeRelease;

function sdeRelease(string $version): SdeRelease
{
    return new SdeRelease('20261228T110000Z', '2026-12-28T11:00:00Z', ['types' => ['version' => $version, 'url' => 'https://example.com/types']]);
}

function actingAsStaticDataAdmin(): void
{
    test()->test_user->givePermissionTo(Permission::findOrCreate('superuser'));
    test()->actingAs(test()->test_user);
}

it('shows that the static data was never imported', function () {
    actingAsStaticDataAdmin();

    $this->get(route('schedules.index'))->assertInertia(fn (Assert $page) => $page
        ->where('static_data', ['is_importing' => false, 'last_import' => null, 'last_failure' => null])
        ->missing('has_new_static_data'));
});

it('shows the last import and the last failure', function () {
    actingAsStaticDataAdmin();
    $this->freezeSecond();
    resolve(SdeImportState::class)->recordImport(sdeRelease('1'));
    resolve(SdeImportState::class)->recordFailure('CCP is down');

    $this->get(route('schedules.index'))->assertInertia(fn (Assert $page) => $page
        ->where('static_data.last_import.released_at', '2026-12-28T11:00:00Z')
        ->where('static_data.last_import.imported_at', now()->toIso8601String())
        ->where('static_data.last_failure', ['failed_at' => now()->toIso8601String(), 'reason' => 'CCP is down']));
});

it('tells whether CCP has new static data', function (string $latestVersion, bool $isNew) {
    actingAsStaticDataAdmin();
    resolve(SdeImportState::class)->recordImport(sdeRelease('1'));
    $this->mock(SdeClient::class)->shouldReceive('latestRelease')->once()->andReturn(sdeRelease($latestVersion));

    foreach (range(1, 2) as $visit) {
        $this->get(route('schedules.index'))->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(fn (Assert $page) => $page->where('has_new_static_data', $isNew)));
    }
})->with([
    'same version' => ['1', false],
    'other version' => ['2', true],
]);

it('asks CCP again after an import', function () {
    actingAsStaticDataAdmin();
    $this->mock(SdeClient::class)->shouldReceive('latestRelease')->twice()->andReturn(sdeRelease('1'), sdeRelease('2'));
    $assertNew = fn (bool $isNew) => $this->get(route('schedules.index'))->assertInertia(fn (Assert $page) => $page
        ->loadDeferredProps(fn (Assert $page) => $page->where('has_new_static_data', $isNew)));

    resolve(SdeImportState::class)->recordImport(sdeRelease('1'));
    $assertNew(false);

    $this->travel(1)->minutes();
    resolve(SdeImportState::class)->recordImport(sdeRelease('2'));
    $assertNew(false);
});

it('still shows the page when CCP is unreachable', function () {
    Exceptions::fake();
    actingAsStaticDataAdmin();
    resolve(SdeImportState::class)->recordImport(sdeRelease('1'));
    $this->mock(SdeClient::class)->shouldReceive('latestRelease')->once()->andThrow(new RuntimeException('unreachable'));

    $this->get(route('schedules.index'))->assertInertia(fn (Assert $page) => $page
        ->has('static_data.last_import')
        ->reload(only: 'has_new_static_data', callback: fn (Assert $page) => $page->missing('has_new_static_data')));
});

it('queues an import', function () {
    Queue::fake();
    actingAsStaticDataAdmin();

    $this->from(route('schedules.index'))
        ->post(route('schedules.sde-import'))
        ->assertRedirect(route('schedules.index'))
        ->assertSessionHas('success');

    Queue::assertPushed(SdeImportJob::class, 1);
    $this->get(route('schedules.index'))->assertInertia(fn (Assert $page) => $page->where('static_data.is_importing', true));
});

it('queues no import without the permission superuser', function () {
    Queue::fake();

    $this->actingAs($this->test_user)->post(route('schedules.sde-import'))->assertForbidden();

    Queue::assertNotPushed(SdeImportJob::class);
});
